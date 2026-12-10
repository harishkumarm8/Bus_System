<?php
require __DIR__.'/config.php';require_role('staff');notifications_route('staff');
$action=is_string($_GET['action']??null)?$_GET['action']:'dashboard';
if(!in_array($action,['dashboard','attendance','history','filter','mark','edit','submit','pdf_data'],true)) {http_response_code(404);page_start('Page not found','staff');echo '<a href="staff.php">Back to dashboard</a>';page_end();exit;}
function staff_report_filter($bus, string $date): array {
    $where="s.bus_no=? AND a.attendance_date=?";$where.=attendance_period()==='All'?' AND (a.attendance_status IS NOT NULL OR a.evening_status IS NOT NULL)':' AND a.attendance_status IS NOT NULL';$params=[$bus,$date];
    foreach(['dept'=>'s.dept','year'=>'s.year','status'=>'a.attendance_status'] as $key=>$column){
        $v=$_GET[$key]??'';if(!is_string($v)||strlen($v)>150)throw new RuntimeException('Invalid report filter.');
        if($v!==''){if($key==='status' && attendance_period()==='All'){$where.=' AND (a.attendance_status=? OR a.evening_status=?)';$params[]=$v;$params[]=$v;}else{$where.=" AND $column=?";$params[]=$v;}}
    }
    $q=$_GET['q']??'';if(!is_string($q)||strlen($q)>100)throw new RuntimeException('Invalid student search.');
    $where.=' AND (s.student_name LIKE ? OR s.reg_no LIKE ?)';$params[]='%'.trim($q).'%';$params[]='%'.trim($q).'%';
    return [$where,$params];
}
if($action==='pdf_data'){
    header('Content-Type: application/json');header('Cache-Control: no-store');
    try{$p=db();$bus=query($p,'SELECT bus_no FROM faculty_access WHERE faculty_id=?',[$_SESSION['user_id']])->fetchColumn();$date=date_value($_GET['date']??date('Y-m-d'));
        [$where,$params]=staff_report_filter($bus?:null,$date);
        $rows=query($p,"SELECT s.*,a.attendance_status,a.staff_user_id,a.attendance_session,a.evening_status,a.evening_staff_user_id FROM students s JOIN attendance a ON a.student_id=s.student_id WHERE $where ORDER BY s.student_name,s.student_id",$params)->fetchAll();
        echo json_encode(['date'=>$date,'period'=>attendance_period(),'search'=>implode(' � ',array_filter([$_GET['q']??'',$_GET['dept']??'',$_GET['year']??'',$_GET['status']??''])),'rows'=>report_staff_names($rows)],JSON_THROW_ON_ERROR);
    }catch(Throwable $ex){http_response_code(400);echo json_encode(['error'=>safe_error($ex)]);}exit;
}
$categories = ['eligible'=>'Eligible students','present'=>'Present','absent'=>'Absent','pending'=>'Not yet marked'];
$dashboard = $action === 'dashboard';
$category = $dashboard && is_string($_GET['category'] ?? null) && isset($categories[$_GET['category']])
    ? $_GET['category'] : null;
$asyncMark=in_array($action,['mark','edit'],true) && ($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='XMLHttpRequest';
$error='';$date=date('Y-m-d');
try {
    $local=db();
    if(in_array($action,['mark','edit','submit'],true)) {
        $staffBus=query($local,'SELECT bus_no FROM faculty_access WHERE faculty_id=?',[$_SESSION['user_id']])->fetchColumn();
        check_post();if(!$staffBus) throw new RuntimeException('No bus is assigned to you. Contact your administrator.');$date=date_value($_POST['date']??'');
        if($action!=='submit') {
            $id=input('student_id',64);$status=input('status',10);
            if(!in_array($status,['Present','Absent'],true)) throw new RuntimeException('Choose Present or Absent.');
            $local->beginTransaction();
            try {
                $studentPayload=raw_query($local,"SELECT payload FROM Attence WHERE record_type='students' AND record_key=? FOR UPDATE",[record_key('students',['student_id'=>$id])])->fetchColumn();
                $student=$studentPayload?json_decode($studentPayload,true,512,JSON_THROW_ON_ERROR):null;
                if(!$student || ($student['bus_no']??null)!==$staffBus || ($student['bus_status']??'')!=='Active' || trim((string)($student['drop_point']??''))==='') throw new RuntimeException('This student is not eligible for attendance on your assigned bus.');
                $existing=raw_query($local,"SELECT payload FROM Attence WHERE record_type='attendance' AND record_key=?",[record_key('attendance',['student_id'=>$id,'attendance_date'=>$date])])->fetchColumn();
                $record=$existing?json_decode($existing,true,512,JSON_THROW_ON_ERROR):['student_id'=>$id,'attendance_date'=>$date,'attendance_status'=>null,'staff_user_id'=>null];
                if(attendance_period()==='Morning'){$record['attendance_status']=$status;$record['staff_user_id']=$_SESSION['user_id'];if(empty($record['evening_manual'])){$record['evening_status']=evening_attendance_open($date)?$status:null;$record['evening_staff_user_id']=evening_attendance_open($date)?$_SESSION['user_id']:null;$record['evening_manual']=false;}}
                else{$record['evening_status']=$status;$record['evening_staff_user_id']=$_SESSION['user_id'];$record['evening_manual']=true;}
                store_put($local,'attendance',$record,array_keys($record));
                $local->commit();
            } catch(Throwable $ex) {$local->rollBack();throw $ex;}
        }
        if($action==='submit') {
            $savedTotals=query($local,"SELECT COALESCE(SUM(a.attendance_status='Present'),0) present,COALESCE(SUM(a.attendance_status='Absent'),0) absent FROM students s LEFT JOIN attendance a ON a.student_id=s.student_id AND a.attendance_date=? WHERE s.bus_no=? AND s.bus_status='Active' AND NULLIF(TRIM(s.drop_point),'') IS NOT NULL",[$date,$staffBus])->fetch();
            $_SESSION['attendance_confirmation']=attendance_period().' | '.display_date($date).' | Present: '.(int)$savedTotals['present'].' / Absent: '.(int)$savedTotals['absent'];
        }
        if($asyncMark){header('Content-Type: application/json');header('Cache-Control: no-store');echo json_encode(['status'=>$status],JSON_THROW_ON_ERROR);exit;}
        $returnDashboard = ($_POST['return_dashboard'] ?? '') === '1';
        $returnCategory = $_POST['category'] ?? null;
        $cardParams = $returnDashboard && is_string($returnCategory) && isset($categories[$returnCategory]) ? ['category'=>$returnCategory] : [];
        go('staff.php?'.http_build_query($cardParams + ['action'=>$returnDashboard?'dashboard':'attendance','period'=>attendance_period(),'date'=>$date,'q'=>input('q',100,false),'page'=>max(1,(int)($_POST['page']??1)),'dept'=>input('dept',150,false),'year'=>input('year',150,false),'status'=>input('filter_status',150,false)]).($cardParams ? '#category-list' : ''));
    }
    $date=date_value($_GET['date']??date('Y-m-d'));
} catch(Throwable $ex) {$error=safe_error($ex);if($asyncMark){http_response_code(400);header('Content-Type: application/json');echo json_encode(['error'=>$error]);exit;}}
$history=$action==='history';page_start($history?'Your attendance history':($action==='dashboard'?'Staff dashboard':'Daily bus attendance'),'staff',$action==='filter'?'attendance':$action);
if($error) echo '<div class="alert alert-danger" role="alert">'.e($error).'</div>';
try {
    $local=db();
    $staffMeta=app_records($local,$dashboard?['faculty_access','buses','bus_drop_points']:['faculty_access','buses']);
    $assignedBusNo=null;
    foreach($staffMeta['faculty_access'] as $fa){if((string)($fa['faculty_id']??'')===(string)$_SESSION['user_id']){$assignedBusNo=$fa['bus_no']??null;break;}}
    $assigned=null;
    if($assignedBusNo){foreach($staffMeta['buses'] as $b){if((string)($b['bus_no']??'')===(string)$assignedBusNo){$assigned=$b;break;}}}
    if($assigned && $dashboard) {
        $dropRows=array_values(array_filter($staffMeta['bus_drop_points'],fn($d)=>(string)($d['bus_no']??'')===(string)$assigned['bus_no']));
        usort($dropRows,fn($a,$b)=>((int)($a['position']??0)<=>(int)($b['position']??0)));
        $stops=array_column($dropRows,'drop_point');
        echo '<section class="panel"><h2 class="heading-5">Bus no: '.e($assigned['bus_no']).'</h2><p><strong>Driver:</strong> '.e($assigned['driver_name']?:'Not entered').' · <strong>Phone:</strong> '.($assigned['driver_phone']?'<a href="tel:'.e(preg_replace('/[^+0-9]/','',$assigned['driver_phone'])).'" aria-label="Call driver">'.e($assigned['driver_phone']).'</a>':'Not entered').'</p><h3 class="heading-6">Drop points</h3><p>'.e(implode(' → ',$stops)?:'No drop points entered yet.').'</p></section>';
    }
    $staffBus=$assigned['bus_no']??null;
    if(!$staffBus) echo '<div class="alert alert-info">No bus is assigned to you. Contact your administrator to see your students.</div>';
    $search=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,100):'';
    $from='FROM students s LEFT JOIN attendance a ON a.student_id=s.student_id AND a.attendance_date=?';$params=[$date];
    $where=$history?'a.staff_user_id=?':"s.bus_status='Active' AND NULLIF(TRIM(s.drop_point),'') IS NOT NULL";
    if($history)$params[]=$_SESSION['user_id'];
    $where.=' AND s.bus_no=?';$params[]=$staffBus;
    $where.=' AND (s.student_name LIKE ? OR s.reg_no LIKE ?)';$params[]='%'.$search.'%';$params[]='%'.$search.'%';
    if($history){[$where,$params]=staff_report_filter($staffBus,$date);$from='FROM students s JOIN attendance a ON a.student_id=s.student_id';}
    $reportOptions=query($local,'SELECT DISTINCT dept,year FROM students WHERE bus_no=?',[$staffBus])->fetchAll();
    if(!$history){foreach(['dept'=>'s.dept','year'=>'s.year','status'=>'a.attendance_status'] as $key=>$column){$value=$_GET[$key]??'';if(!is_string($value)||strlen($value)>150)throw new RuntimeException('Invalid attendance filter.');if($value!==''){if($key==='status' && $value==='Not yet marked'){$where.=' AND a.attendance_status IS NULL';}else{$where.=" AND $column=?";$params[]=$value;}}}}
    if ($dashboard) {
        $context = ['action'=>'dashboard','date'=>$date,'period'=>attendance_period(),'q'=>$search,
                    'dept'=>$_GET['dept'] ?? '', 'year'=>$_GET['year'] ?? '', 'status'=>$_GET['status'] ?? ''];
        $summary = query($local, "SELECT COUNT(*) eligible,
            COUNT(CASE WHEN a.attendance_status='Present' THEN 1 END) present,
            COUNT(CASE WHEN a.attendance_status='Absent' THEN 1 END) absent,
            COUNT(CASE WHEN a.attendance_status IS NULL THEN 1 END) pending
            $from WHERE $where", $params)->fetch();
        ?>
        <section class="stats" id="attendance-summary" aria-label="Attendance summary">
        <?php foreach ($categories as $key => $label): ?>
            <a class="stat attendance-stat" href="?<?=e(http_build_query($context + ['category'=>$key]))?>#category-list" <?=$category === $key ? 'aria-current="true"' : ''?>>
                <span class="caption-2"><?=e($label)?></span><strong class="heading-3"><?=e((string)$summary[$key])?></strong>
            </a>
        <?php endforeach; ?>
        </section>
        <?php
        if ($category === 'pending') {
            $where .= ' AND a.attendance_status IS NULL';
        } elseif ($category === 'present' || $category === 'absent') {
            $where .= ' AND a.attendance_status=?';
            $params[] = $categories[$category];
        }
    }
    $total=$dashboard?(int)($summary[$category??'eligible']??0):(int)query($local,"SELECT COUNT(*) $from WHERE $where",$params)->fetchColumn();$page=max(1,min((int)($_GET['page']??1),max(1,(int)ceil($total/25))));$offset=($page-1)*25;
    $rows=query($local,"SELECT s.*,a.attendance_status,a.attendance_session,a.evening_status $from WHERE $where ORDER BY s.student_name,s.student_id LIMIT 25 OFFSET $offset",$params)->fetchAll();
?>
<section class="panel<?=!$dashboard?' attendance-page-panel':''?>" <?=$category ? 'id="category-list" tabindex="-1" aria-labelledby="category-title"' : ''?>><div class="section-title"><div><h2 class="heading-5" <?=$category ? 'id="category-title"' : ''?>><?=$category ? e($categories[$category]) : ($history?'Student attendance report':'Student attendance')?></h2><?php if($history):?><p class="caption-2">Review saved attendance for students on your assigned bus.</p><?php endif;?></div><?php if($category):?><a class="btn btn-outline-secondary" href="?<?=e(http_build_query($context))?>#attendance-summary">Close list</a><?php endif;?><?php if($history):?><div class="report-downloads"><button type="button" id="download-report-pdf" class="btn btn-primary" data-url="?<?=e(http_build_query(array_merge(array_intersect_key($_GET,array_flip(['date','q','dept','year','status','period'])),['action'=>'pdf_data'])))?>"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Download PDF</button><button type="button" id="download-report-word" class="btn btn-outline-secondary" data-url="?<?=e(http_build_query(array_merge(array_intersect_key($_GET,array_flip(['date','q','dept','year','status','period'])),['action'=>'pdf_data'])))?>"><i class="bi bi-file-earmark-word" aria-hidden="true"></i> Download Word</button></div><?php else:?><span class="status pending"><?=e(display_date($date))?></span><?php endif;?></div><p id="pdf-feedback" role="status" class="caption-2"></p><form class="toolbar auto-filter" method="get"><input type="hidden" name="action" value="<?=$dashboard?'dashboard':($history?'history':'attendance')?>"><?php if($category):?><input type="hidden" name="category" value="<?=e($category)?>"><?php endif;?><?php attendance_period_field($history);?><label>Attendance date<input class="form-control" type="date" name="date" value="<?=e($date)?>" min="2000-01-01" max="<?=date('Y-m-d')?>" required></label><label class="search-field">Search students<input class="form-control" name="q" maxlength="100" placeholder="Name or register number" value="<?=e($search)?>"></label><?php foreach(['dept'=>'Department','year'=>'Year','status'=>'Attendance'] as $key=>$label): $options=$key==='status'?($history?['Present','Absent']:['Present','Absent','Not yet marked']):array_values(array_unique(array_filter(array_column($reportOptions,$key),fn($v)=>$v!==null && $v!=='')));sort($options);?><label><?=e($label)?><select class="form-select" name="<?=e($key)?>"><option value="">All</option><?php foreach($options as $option):?><option value="<?=e($option)?>" <?=($_GET[$key]??'')===(string)$option?'selected':''?>><?=e($option)?></option><?php endforeach;?></select></label><?php endforeach;?></form>
<div class="table-responsive"><table class="table staff-attendance-table"><thead><tr><th>Student name</th><th aria-label="Department">Dept</th><th>Year</th><th>Attendance</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><strong><?=e($r['student_name'])?></strong><?php if($category):?><small>Reg. <?=e($r['reg_no'] ?? '')?></small><?php endif;?></td><td><?=e($r['dept']?:'Unassigned')?></td><td><?=e($r['year']??'Unassigned')?></td><td><?php if($history):?><div class="session-summary"><span class="session-result"><span class="session-label"><?=attendance_period()==='All'?'Morning':e($r['attendance_session'])?></span><?=badge($r['attendance_status'])?></span><?php if(attendance_period()==='All'):?><span class="session-divider" aria-hidden="true">/</span><span class="session-result"><span class="session-label">Evening</span><?=badge($r['evening_status'])?></span><?php endif;?></div><?php elseif($r['bus_status']==='Active' && trim((string)$r['drop_point'])!==''):?><form class="attendance-actions" method="post" action="staff.php?action=<?=$r['attendance_status']?'edit':'mark'?>"><?php csrf_field();?><?php if($dashboard):?><input type="hidden" name="return_dashboard" value="1"><?php if($category):?><input type="hidden" name="category" value="<?=e($category)?>"><?php endif;?><?php endif;?><input type="hidden" name="period" value="<?=e(attendance_period())?>"><input type="hidden" name="student_id" value="<?=e($r['student_id'])?>"><input type="hidden" name="date" value="<?=e($date)?>"><input type="hidden" name="q" value="<?=e($search)?>"><?php foreach(['dept','year','status'] as $filterKey):?><input type="hidden" name="<?=$filterKey==='status'?'filter_status':$filterKey?>" value="<?=e($_GET[$filterKey]??'')?>"><?php endforeach;?><input type="hidden" name="page" value="<?=$page?>"><button class="btn btn-sm btn-present" name="status" value="Present" aria-label="Mark <?=e($r['student_name'])?> present" aria-pressed="<?=$r['attendance_status']==='Present'?'true':'false'?>" <?=$r['attendance_status']==='Present'?'disabled':''?>><i class="bi bi-check2" aria-hidden="true"></i> Present</button><button class="btn btn-sm btn-absent" name="status" value="Absent" aria-label="Mark <?=e($r['student_name'])?> absent" aria-pressed="<?=$r['attendance_status']==='Absent'?'true':'false'?>" <?=$r['attendance_status']==='Absent'?'disabled':''?>><i class="bi bi-x" aria-hidden="true"></i> Absent</button></form><?php else:?>Inactive assignment<?php endif;?></td></tr><?php endforeach;?></tbody></table></div>
<?php if(!$history && $staffBus):?>
<form method="post" action="staff.php?action=submit" class="report-bottom-actions">
<?php csrf_field();?>
<input type="hidden" name="period" value="<?=e(attendance_period())?>">
<input type="hidden" name="date" value="<?=e($date)?>">
<input type="hidden" name="return_dashboard" value="<?=$dashboard?'1':'0'?>">
<input type="hidden" name="category" value="<?=e($category??'')?>">
<input type="hidden" name="q" value="<?=e($search)?>">
<input type="hidden" name="page" value="<?=$page?>">
<?php foreach(['dept','year','status'] as $filterKey):?>
<input type="hidden" name="<?=$filterKey==='status'?'filter_status':$filterKey?>" value="<?=e($_GET[$filterKey]??'')?>">
<?php endforeach;?>
<button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle" aria-hidden="true"></i> Submit</button>
</form>
<?php endif;?>
<?php if(!$rows):?><div class="empty-state"><i class="bi bi-calendar2-check" aria-hidden="true"></i><h3 class="heading-6"><?=$history?'No records for this date':'No students to display'?></h3><p><?=$history?'Try another date or change the filters.':'Try a different search, or ask your admin to synchronize students and activate their transport assignments.'?></p></div><?php endif;pager($total,$page,($category ? ['category'=>$category] : []) + ['action'=>$dashboard?'dashboard':($history?'history':'attendance'),'date'=>$date,'period'=>attendance_period(),'q'=>$search,'dept'=>$_GET['dept']??'','year'=>$_GET['year']??'','status'=>$_GET['status']??'']);?><?php if($history):?><div class="report-bottom-actions"><button type="button" class="btn btn-primary download-pdf-bottom"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Download PDF</button></div><?php endif;?></section>
<?php } catch(Throwable $ex) {if(!$error) echo '<div class="alert alert-danger">'.e(safe_error($ex)).'</div>';}page_end($history);
