<?php
require __DIR__.'/config.php';require_role('admin');notifications_route('admin');
$action=is_string($_GET['action']??null)?$_GET['action']:'dashboard';
if(!in_array($action,['dashboard','students','sync_students','inspect','update_student','reports','export','pdf_data','faculty','update_faculty','add_bus','buses'],true)) { http_response_code(404);page_start('Page not found','admin');echo '<a href="admin.php">Back to dashboard</a>';page_end();exit; }
$cardLabels = ['total'=>'Synchronized students','active_buses'=>'Active buses','inactive_buses'=>'Inactive buses','active_drops'=>'Active drop points'];
$card = is_string($_GET['card'] ?? null) && isset($cardLabels[$_GET['card']]) ? $_GET['card'] : null;
$origin = ($_GET['origin'] ?? $action) === 'dashboard' ? 'dashboard' : 'students';
$cardContext = $card ? ['card'=>$card,'origin'=>$origin] : [];
$cardReturn = 'admin.php?'.http_build_query(['action'=>$origin]+$cardContext).'#admin-card-list';
$error='';$schema=[];
try {
    $local=db();
    if($action==='sync_students' && $_SERVER['REQUEST_METHOD']==='POST') {
        check_post();$ERP=db(true);
        require_columns($ERP,'erp_student',['stu_id','stu_regno','stu_fname','stu_lname','stu_dept','cls_id','stu_transport']);
        $year='NULL';$join='';
        if(CLASS_TABLE!=='' || CLASS_ID_COLUMN!=='' || CLASS_YEAR_COLUMN!=='') {
            require_columns($ERP,CLASS_TABLE,[CLASS_ID_COLUMN,CLASS_YEAR_COLUMN]);
            $ct=ident(CLASS_TABLE);$ci=ident(CLASS_ID_COLUMN);$cy=ident(CLASS_YEAR_COLUMN);
            if($ERP->query("SELECT $ci FROM $ct GROUP BY $ci HAVING COUNT(*)>1 LIMIT 1")->fetch()) throw new RuntimeException('The configured class identifier is not unique. Check the class mapping.');
            $year='c.'.$cy;$join=" LEFT JOIN $ct c ON c.$ci=s.cls_id";
        }
        $source=query($ERP,"SELECT s.stu_id,s.stu_regno,s.stu_fname,s.stu_lname,s.stu_dept,$year AS academic_year FROM erp_student s $join WHERE s.stu_transport=?",['yes']);
        $batch=[];
        while($s=$source->fetch()) {
            if(trim((string)$s['stu_id'])==='') throw new RuntimeException('A ERP student has an empty ID. Synchronization was rolled back.');
            $yr=academic_year($s['academic_year']);
            $batch[]=['student_id'=>(string)$s['stu_id'],'reg_no'=>(string)$s['stu_regno'],'student_name'=>trim($s['stu_fname'].' '.$s['stu_lname']),'year'=>$yr,'dept'=>student_department((string)$s['stu_regno'],$yr),'bus_no'=>null,'drop_point'=>null,'drop_point_status'=>'Inactive','bus_status'=>'Inactive'];
        }
        $local->beginTransaction();
        try {
            store_put_batch($local,'students',$batch,['reg_no','student_name','year','dept']);
            $local->commit();
        } catch(Throwable $ex) { $local->rollBack();throw $ex; }
        $count=count($batch);
        $_SESSION['sync_count']=$count;flash("Synchronized $count eligible students. Existing transport assignments were preserved.");go('admin.php?action=students');
    }
    if($action==='inspect') {
        check_post();$ERP=db(true);
        foreach($ERP->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) $schema[$table]=columns($ERP,$table);
    }
    if($action==='add_bus' && $_SERVER['REQUEST_METHOD']==='POST') {
        check_post();$bus=input('bus_no',50);$driver=input('driver_name',150);$phone=input('driver_phone',25);$original=input('original_bus',50,false);
        if(!preg_match('/^[+0-9 ()-]{7,25}$/D',$phone) || strlen(preg_replace('/[^0-9]/','',$phone))<7) throw new RuntimeException('Enter a valid driver phone number.');
        $points=$_POST['drop_points']??[];
        if(!is_array($points)||count($points)>20) throw new RuntimeException('Enter up to 20 drop points.');
        $clean=[];foreach($points as $point) { if(!is_string($point)||strlen(trim($point))>150) throw new RuntimeException('Invalid drop point name.');if(trim($point)!=='')$clean[]=trim($point); }
        if(!$clean) throw new RuntimeException('Enter at least one drop point.');
        if(count(array_unique(array_map('strtolower',$clean)))!==count($clean)) throw new RuntimeException('Drop point names must be unique for this bus.');
        $staffIds=$_POST['staff_ids']??[];
        if(!is_array($staffIds)||count($staffIds)>200) throw new RuntimeException('Invalid staff selection.');
        $selected=[];
        foreach($staffIds as $staffId) {
            if(!is_string($staffId)||strlen($staffId)>64) throw new RuntimeException('Invalid faculty ID.');
            if($staffId==='')continue;
            if(in_array($staffId,$selected,true))throw new RuntimeException('Choose each staff member only once.');
            if(!query(db(true),'SELECT f_id FROM erp_faculty WHERE f_id=?',[$staffId])->fetch())throw new RuntimeException('Selected faculty no longer exists.');
            $selected[]=$staffId;
        }
        $local->beginTransaction();
        try {
            if($original==='') store_put($local,'buses',['bus_no'=>$bus,'driver_name'=>$driver,'driver_phone'=>$phone]);
            else {
                validate_bus($local,$original);
                if($original!==$bus) {
                    if(query($local,'SELECT bus_no FROM buses WHERE bus_no=?',[$bus])->fetch()) throw new RuntimeException('This bus number already exists. Choose another number.');
                    raw_query($local,"UPDATE Attence SET record_key=?,payload=JSON_SET(payload,'$.bus_no',?) WHERE record_type='buses' AND record_key=?",[record_key('buses',['bus_no'=>$bus]),$bus,record_key('buses',['bus_no'=>$original])]);
                    raw_query($local,"UPDATE Attence SET payload=JSON_SET(payload,'$.bus_no',?) WHERE record_type IN ('students','faculty_access','notifications') AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.bus_no'))=?",[$bus,$original]);
                    store_delete($local,'bus_drop_points','bus_no',$original);
                }
                store_update($local,'buses',['bus_no'=>$bus],['driver_name'=>$driver,'driver_phone'=>$phone]);
            }
            store_delete($local,'bus_drop_points','bus_no',$bus);
            $dropRows=[];foreach($clean as $i=>$point)$dropRows[]=['bus_no'=>$bus,'position'=>$i+1,'drop_point'=>$point];
            store_put_batch($local,'bus_drop_points',$dropRows);
            foreach(query($local,'SELECT faculty_id FROM faculty_access WHERE bus_no=?',[$bus])->fetchAll(PDO::FETCH_COLUMN) as $fid)store_update($local,'faculty_access',['faculty_id'=>$fid],['bus_no'=>null]);
            $staffRows=[];foreach($selected as $staffId)$staffRows[]=['faculty_id'=>$staffId,'access_enabled'=>1,'bus_no'=>$bus];
            store_put_batch($local,'faculty_access',$staffRows,['bus_no']);
            $local->commit();
        } catch(Throwable $ex) { $local->rollBack();throw $ex; }
        flash('Bus, driver, drop points and staff in charge saved.');go($card ? $cardReturn : 'admin.php?action=add_bus');
    }
    if($action==='update_faculty') {
        check_post();$id=input('faculty_id',64);$bus=input('bus_no',50,false);$enabled=input('access_enabled',1);
        if(!in_array($enabled,['0','1'],true)) throw new RuntimeException('Choose Enabled or Disabled.');
        if(!query(db(true),'SELECT f_id FROM erp_faculty WHERE f_id=?',[$id])->fetch()) throw new RuntimeException('Faculty not found in ERP.');
        validate_bus($local,$bus);
        store_put($local,'faculty_access',['faculty_id'=>$id,'access_enabled'=>(int)$enabled,'bus_no'=>$bus?:null],['access_enabled','bus_no']);
        flash('Faculty access and bus assignment saved.');go('admin.php?action=faculty');
    }
    if($action==='update_student') {
        check_post();$id=input('student_id',64);$bus=input('bus_no',50,false);$drop=input('drop_point',150,false);$bs=input('bus_status',20);$ds=$drop!==''?'Active':'Inactive'; // Legacy column follows the drop point name automatically.
        $reason='';$note='';
        if(($_POST['not_available']??'')==='1'){$reason=input('unavailable_reason',50);if(!in_array($reason,['Final semester','Own vehicle','Others'],true))throw new RuntimeException('Choose a reason for not being available.');if($reason==='Others')$note=input('unavailable_note',300);$bs='Inactive';}
        if(!in_array($bs,['Active','Inactive'],true)) throw new RuntimeException('Invalid transport status.');
        validate_bus($local,$bus);
        if($drop!=='' && ($bus==='' || !query($local,'SELECT position FROM bus_drop_points WHERE bus_no=? AND drop_point=?',[$bus,$drop])->fetch())) throw new RuntimeException('Choose a drop point from the selected bus route.');
        if($bs==='Active' && ($bus==='' || $drop==='')) throw new RuntimeException('Assign a bus and drop point before activating them.');
        if(!query($local,'SELECT student_id FROM students WHERE student_id=?',[$id])->fetch()) throw new RuntimeException('Student not found.');
        store_update($local,'students',['student_id'=>$id],['bus_no'=>$bus?:null,'drop_point'=>$drop?:null,'bus_status'=>$bs,'drop_point_status'=>$ds,'unavailable_reason'=>$reason?:null,'unavailable_note'=>$note?:null]);
        flash('Student transport details saved.');go($card ? $cardReturn : 'admin.php?action=students');
    }
    $date=date_value($_GET['date']??date('Y-m-d'));
    $search=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,100):'';
    $where='(s.student_name LIKE ? OR s.reg_no LIKE ?)';$params=['%'.$search.'%','%'.$search.'%'];
    $reportFilters=['period'=>attendance_period()];
    if(in_array($action,['reports','export','pdf_data'],true)) foreach(['bus_no'=>'s.bus_no','dept'=>'s.dept','year'=>'s.year','status'=>'a.attendance_status'] as $key=>$column){
        $value=$_GET[$key]??'';if(!is_string($value)||strlen($value)>150)throw new RuntimeException('Invalid report filter.');
        $reportFilters[$key]=$value;if($value!==''){if($key==='status' && attendance_period()==='All'){$where.=' AND (a.attendance_status=? OR a.evening_status=?)';$params[]=$value;$params[]=$value;}else{$where.=" AND $column=?";$params[]=$value;}}
    }
    if(in_array($action,['reports','export','pdf_data'],true))$where.=attendance_period()==='All'?' AND (a.attendance_status IS NOT NULL OR a.evening_status IS NOT NULL)':' AND a.attendance_status IS NOT NULL';
    if($action==='pdf_data') {
        $rows=query($local,"SELECT s.student_id,s.student_name,s.reg_no,s.year,s.dept,s.bus_no,s.drop_point,a.attendance_status,a.staff_user_id,a.attendance_session,a.evening_status,a.evening_staff_user_id FROM attendance a JOIN students s ON s.student_id=a.student_id WHERE a.attendance_date=? AND $where ORDER BY s.student_name,s.student_id",array_merge([$date],$params))->fetchAll();
        header('Content-Type: application/json; charset=utf-8');echo json_encode(['date'=>$date,'period'=>attendance_period(),'search'=>$search,'rows'=>report_staff_names($rows)],JSON_THROW_ON_ERROR);exit;
    }
    if($action==='export') {
        $rows=query($local,"SELECT a.attendance_date,s.student_id,s.student_name,s.reg_no,s.year,s.dept,s.bus_no,s.drop_point,a.attendance_status,a.staff_user_id,a.attendance_session,a.evening_status,a.evening_staff_user_id FROM attendance a JOIN students s ON s.student_id=a.student_id WHERE a.attendance_date=? AND $where ORDER BY s.student_name",array_merge([$date],$params));
        header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="attendance-'.$date.'.csv"');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Date','Student ID','Name','Register number','Year','Department','Bus','Drop point','Morning / Selected status','Faculty ID','Session','Evening status','Evening faculty ID']);
        while($row=$rows->fetch(PDO::FETCH_NUM)) { $row[0]=display_date((string)$row[0]); foreach($row as &$cell) { $cell=(string)$cell;if(preg_match('/^[\s]*[=+@-]|^[\t\r\n]/u',$cell))$cell="'".$cell; }unset($cell);fputcsv($out,$row); }fclose($out);exit;
    }
} catch(Throwable $ex) { if($action==='pdf_data'){http_response_code(400);header('Content-Type: application/json');echo json_encode(['error'=>safe_error($ex)]);exit;} $error=safe_error($ex); }
$titles=['buses'=>'Bus management','faculty'=>'Faculty management','update_faculty'=>'Faculty management','add_bus'=>'Add bus','dashboard'=>'Transport overview','students'=>'Student management','sync_students'=>'Synchronize students','inspect'=>'ERP schema inspection','update_student'=>'Student management','reports'=>'Attendance reports','export'=>'Attendance reports'];
page_start($titles[$action],'admin',$action==='inspect'?'sync_students':$action);
if($error)echo '<div class="alert alert-danger" role="alert">'.e($error).'</div>';
try {
    $local=db();
    if(in_array($action,['add_bus','buses'],true)) { render_bus_management($local,$cardContext,$action==='buses'); } elseif(in_array($action,['faculty','update_faculty'],true)) { render_faculty_management($local); } elseif($action==='sync_students'||$action==='inspect') { ?>
    <section class="panel"><h2 class="heading-5">Bring your student directory up to date</h2><p>Students are read from the imported local ERP database. Only students with transport set to yes are imported. Bus assignments and existing local students are preserved.</p><p class="caption-2">Student year is mapped from the ERP class semester. Department uses the college register code mapping, with H&amp;S for first year UG students. Passed out or unrecognized class values remain unassigned. Newly imported students start inactive.</p><form method="post" action="admin.php?action=sync_students"><?php csrf_field();?><button class="btn btn-primary" type="submit"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Synchronize students</button></form></section>
    <section class="panel"><h2 class="heading-5">Inspect ERP structure</h2><p>Read table and column names without exposing faculty credentials or changing ERP data. Verify password storage against your existing ERP authentication code.</p><form method="post" action="admin.php?action=inspect"><?php csrf_field();?><button class="btn btn-outline-secondary">Inspect schema</button></form><?php foreach($schema as $t=>$cols)echo '<h3 class="heading-6 schema-title">'.e($t).'</h3><p>'.e(implode(', ',$cols)).'</p>';?></section>
    <?php } elseif(in_array($action,['reports','export'],true)) {
        $date=$date??date('Y-m-d');$search=$search??'';
        $presentExpr=attendance_period()==='All'?"COALESCE(a.attendance_status='Present',0)+COALESCE(a.evening_status='Present',0)":"a.attendance_status='Present'";
        $absentExpr=attendance_period()==='All'?"COALESCE(a.attendance_status='Absent',0)+COALESCE(a.evening_status='Absent',0)":"a.attendance_status='Absent'";
        $reportBase=array_merge($reportFilters,['action'=>'reports','date'=>$date,'q'=>$search]);
        $reportCardLinks=[
            'Present'=>'?'.http_build_query(array_merge($reportBase,['status'=>'Present'])).'#daily-report',
            'Absent'=>'?'.http_build_query(array_merge($reportBase,['status'=>'Absent'])).'#daily-report',
        ];
        $activeReportCard=in_array($reportFilters['status']??'',['Present','Absent'],true)?$reportFilters['status']:null;
        $counts=query($local,"SELECT COUNT(*) total,SUM($presentExpr) AS present,SUM($absentExpr) AS absent FROM attendance a JOIN students s ON s.student_id=a.student_id WHERE a.attendance_date=? AND $where",array_merge([$date],$params))->fetch();stats(['Present'=>$counts['present']??0,'Absent'=>$counts['absent']??0,'Report date'=>display_date($date)],$reportCardLinks,$activeReportCard);
        $reportOptions=query($local,'SELECT DISTINCT bus_no,dept,year FROM students')->fetchAll();
        $total=(int)($counts['total']??0);$page=max(1,min((int)($_GET['page']??1),max(1,(int)ceil($total/25))));$offset=($page-1)*25;
        $rows=report_staff_names(query($local,"SELECT s.*,a.attendance_status,a.staff_user_id,a.attendance_session,a.evening_status,a.evening_staff_user_id FROM attendance a JOIN students s ON s.student_id=a.student_id WHERE a.attendance_date=? AND $where ORDER BY s.student_name,s.student_id LIMIT 25 OFFSET $offset",array_merge([$date],$params))->fetchAll());
        $recordedByNames=[];
        foreach($rows as $r){if(!empty($r['staff_user_id']))$recordedByNames[(string)$r['staff_user_id']]=$r['staff_name'];if(!empty($r['evening_staff_user_id']))$recordedByNames[(string)$r['evening_staff_user_id']]=$r['evening_staff_name'];}
        ?>
        <section class="panel" id="daily-report" tabindex="-1"><div class="section-title"><h2 class="heading-5">Daily attendance report</h2><div class="report-downloads"><button type="button" id="download-report-pdf" class="btn btn-primary" data-url="?<?=e(http_build_query(array_merge($reportFilters,['action'=>'pdf_data','date'=>$date,'q'=>$search])))?>"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Download PDF</button><button type="button" id="download-report-word" class="btn btn-outline-secondary" data-url="?<?=e(http_build_query(array_merge($reportFilters,['action'=>'pdf_data','date'=>$date,'q'=>$search])))?>"><i class="bi bi-file-earmark-word" aria-hidden="true"></i> Download Word</button></div></div><p id="pdf-feedback" role="status" class="caption-2"></p><form class="toolbar auto-filter" method="get"><input type="hidden" name="action" value="reports"><?php attendance_period_field(true);?><label>Date<input class="form-control" type="date" name="date" value="<?=e($date)?>" min="2000-01-01" max="<?=date('Y-m-d')?>"></label><label class="search-field">Search students<input class="form-control" name="q" value="<?=e($search)?>" placeholder="Name or register number"></label><?php foreach(['bus_no'=>'Bus','dept'=>'Department','year'=>'Year','status'=>'Attendance'] as $key=>$label):$options=$key==='status'?['Present','Absent']:array_values(array_unique(array_filter(array_column($reportOptions,$key),fn($v)=>$v!==null && $v!=='')));sort($options);?><label><?=e($label)?><select name="<?=e($key)?>" class="form-select"><option value="">All</option><?php foreach($options as $option):?><option value="<?=e($option)?>" <?=($reportFilters[$key]??'')===(string)$option?'selected':''?>><?=e($option)?></option><?php endforeach;?></select></label><?php endforeach;?></form><div class="table-responsive"><table class="table report-table"><thead><tr><th>Student</th><th>Register number</th><th>Bus / drop point</th><?php if(attendance_period()==='All'):?><th>Morning / Evening</th><?php else:?><th>Session</th><th>Status</th><?php endif;?><th>Recorded by</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><strong><?=e($r['student_name'])?></strong><small><?=e($r['dept']?:'Unassigned')?></small></td><td><?=e($r['reg_no'])?></td><td><?=e($r['bus_no']?:'Unassigned')?><small><?=e($r['drop_point']?:'Unassigned')?></small></td><?php if(attendance_period()==='All'):?><td><?=badge($r['attendance_status'])?> / <?=badge($r['evening_status'])?></td><?php else:?><td><?=e($r['attendance_session'])?></td><td><?=badge($r['attendance_status'])?></td><?php endif;?><td><?=e(($recordedByNames[(string)$r['staff_user_id']]??'')?:'Not recorded')?><?php if(attendance_period()==='All' && !empty($r['evening_staff_user_id']) && $r['evening_staff_user_id']!==$r['staff_user_id']):?><small>Evening: <?=e($recordedByNames[(string)$r['evening_staff_user_id']]??'Unknown staff')?></small><?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php if(!$rows)echo '<div class="empty-state"><i class="bi bi-calendar2-check"></i><h3 class="heading-6">No attendance records</h3><p>Choose another date or ask staff to mark attendance.</p></div>';pager($total,$page,array_merge($reportFilters,['action'=>'reports','date'=>$date,'q'=>$search]));?><div class="report-bottom-actions"><button type="button" class="btn btn-primary download-pdf-bottom"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Download PDF</button></div></section>
    <?php } else {
        $appData=app_records($local,['students','buses','bus_drop_points']);
        $allStudents=$appData['students'];
        $activeBuses=[];$inactiveBuses=[];$activeDrops=[];
        foreach($allStudents as $s){
            $busVal=trim((string)($s['bus_no']??''));
            if(($s['bus_status']??'')==='Active'){
                if($busVal!=='')$activeBuses[$busVal]=true;
                $dropVal=trim((string)($s['drop_point']??''));
                if($dropVal!=='')$activeDrops[$dropVal]=true;
            }elseif(($s['bus_status']??'')==='Inactive' && $busVal!==''){
                $inactiveBuses[$busVal]=true;
            }
        }
        $summary=['total'=>count($allStudents),'active_buses'=>count($activeBuses),'inactive_buses'=>count($inactiveBuses),'active_drops'=>count($activeDrops)];
        $assignment = $card && $card !== 'total' && is_string($_GET['assignment'] ?? null) ? $_GET['assignment'] : '';
        if ($action === 'dashboard' || ($card && $origin === 'dashboard')): ?>
        <section class="stats" id="admin-summary" aria-label="Transport summary">
        <?php foreach ($cardLabels as $key=>$label): ?>
            <a class="stat attendance-stat" href="<?=($card === $key && $assignment === '') ? '#admin-card-list' : '?'.e(http_build_query(['action'=>$origin,'card'=>$key])).'#admin-card-list'?>" <?=$card === $key ? 'aria-current="true"' : ''?>>
                <span class="caption-2"><?=e($label)?></span><strong class="heading-3"><?=e((string)$summary[$key])?></strong>
            </a>
        <?php endforeach; ?></section>
        <?php endif;
        if ($card && $card !== 'total' && $assignment === '') {
            admin_transport_list($appData, $card, $cardLabels[$card], $cardContext);
        } else {
        $buses=array_values(array_unique(array_filter(array_column($appData['buses'],'bus_no'),fn($v)=>$v!==null&&$v!=='')));
        sort($buses,SORT_STRING);
        $dropRows=$appData['bus_drop_points'];
        usort($dropRows,fn($a,$b)=>strcmp((string)($a['bus_no']??''),(string)($b['bus_no']??''))?:((int)($a['position']??0)<=>(int)($b['position']??0)));
        $routePoints=[];foreach($dropRows as $stop)$routePoints[$stop['bus_no']][]=$stop['drop_point'];
        $search=$search??'';
        $filters=[];$filterOptions=['year'=>[],'dept'=>[],'bus_no'=>[]];
        foreach($allStudents as $s){
            foreach(['year','dept','bus_no'] as $field){
                $v=$s[$field]??null;
                if($v!==null && $v!=='')$filterOptions[$field][(string)$v]=true;
            }
        }
        foreach(['year'=>'Year','dept'=>'Department','bus_no'=>'Bus'] as $field=>$label) {
            $value=$_GET[$field]??'';
            if(!is_string($value)||strlen($value)>150) throw new RuntimeException('Invalid student filter.');
            $filters[$field]=$value;
            $filterOptions[$field]=array_keys($filterOptions[$field]);
            sort($filterOptions[$field],SORT_STRING);
            if($value!=='' && $value!=='unassigned' && strncmp($value,'value:',6)!==0) throw new RuntimeException('Invalid student filter.');
        }
        $directoryContext = $cardContext;
        if ($assignment !== '') $directoryContext['assignment'] = $assignment;
        $filtered=$search!=='' || count(array_filter($filters,fn($value)=>$value!==''))>0;
        $matching=[];
        $targetStatus=$card==='inactive_buses'?'Inactive':'Active';
        foreach($allStudents as $s){
            if($search!=='' && stripos((string)($s['student_name']??''),$search)===false && stripos((string)($s['reg_no']??''),$search)===false) continue;
            $ok=true;
            foreach($filters as $field=>$value){
                if($value==='unassigned'){if(($s[$field]??null)!==null && $s[$field]!==''){$ok=false;break;}}
                elseif($value!==''){if((string)($s[$field]??'')!==substr($value,6)){$ok=false;break;}}
            }
            if(!$ok) continue;
            if($assignment!==''){
                if(($s['bus_status']??'')!==$targetStatus) continue;
                $cmp=$card==='active_drops'?trim((string)($s['drop_point']??'')):(string)($s['bus_no']??'');
                if($cmp!==$assignment) continue;
            }
            $matching[]=$s;
        }
        usort($matching,fn($a,$b)=>strcasecmp((string)($a['student_name']??''),(string)($b['student_name']??''))?:strcmp((string)($a['student_id']??''),(string)($b['student_id']??'')));
        $total=count($matching);
        $page=max(1,min((int)($_GET['page']??1),max(1,(int)ceil($total/25))));$offset=($page-1)*25;
        $rows=array_slice($matching,$offset,25);
        $compactDashboardDirectory=($action==='dashboard' && !$card); ?>
        <?php if($compactDashboardDirectory): ?>
        <section class="panel dashboard-directory-mobile" aria-label="Student Directory"><h2 class="heading-5">Student Directory</h2><a class="btn btn-primary btn-sm" href="admin.php?action=students">View</a></section>
        <?php endif; ?>
        <section class="panel<?=$compactDashboardDirectory?' dashboard-directory-full':''?>" <?=$card?'id="admin-card-list" tabindex="-1" aria-labelledby="admin-card-heading"':''?>><div class="section-title"><div><h2 class="heading-5" id="admin-card-heading"><?=e($assignment !== '' ? $cardLabels[$card].' · '.$assignment : ($card ? $cardLabels[$card] : 'Student directory'))?></h2><p class="caption-2">Manage bus assignments and drop points for your students.</p></div><?php if($card):?><a class="btn btn-outline-secondary" href="<?=e($assignment !== '' ? $cardReturn : '?action='.$origin.'#admin-summary')?>"><?=$assignment !== '' ? 'Back to list' : 'Close list'?></a><?php endif;?><a class="btn btn-primary" href="?action=sync_students"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Synchronize students</a></div><form class="toolbar student-filters auto-filter" method="get"><input type="hidden" name="action" value="<?=e($card ? $origin : 'students')?>"><?php foreach($directoryContext as $key=>$value):?><input type="hidden" name="<?=e($key)?>" value="<?=e($value)?>"><?php endforeach;?><label class="search-field">Search directory<input class="form-control" name="q" value="<?=e($search)?>" placeholder="Student name or register number"></label><?php foreach(['year'=>'Year','dept'=>'Department','bus_no'=>'Bus'] as $field=>$label):?><label><?=e($label)?><select class="form-select" name="<?=e($field)?>"><option value="">All <?=e(strtolower($label))?> values</option><option value="unassigned" <?=$filters[$field]==='unassigned'?'selected':''?>>Unassigned</option><?php foreach($filterOptions[$field] as $option):?><option value="<?=e('value:'.$option)?>" <?=$filters[$field]==='value:'.$option?'selected':''?>><?=e($option)?></option><?php endforeach;?></select></label><?php endforeach;?><a class="btn btn-outline-secondary" href="?<?=e(http_build_query(['action'=>$card ? $origin : 'students']+$directoryContext))?>">Reset</a></form><ul class="directory-mobile" aria-label="Student directory">
        <?php foreach ($rows as $index => $student): ?>
            <li><div><strong><?=e($student['student_name'])?></strong>
                <span>Reg. no. <?=e($student['reg_no'])?></span>
                <span>Year: <?=e($student['year'] ?? 'Unassigned')?> · Dept: <?=e($student['dept'] ?: 'Unassigned')?></span>
            </div><button type="button" class="btn btn-outline-secondary btn-sm" data-row="<?=$index?>" aria-haspopup="dialog" aria-controls="studentDetails" aria-label="View details for <?=e($student['student_name'])?>, <?=e($student['reg_no'])?>">View</button></li>
        <?php endforeach; ?>
        </ul><div class="table-responsive student-directory-table"><table class="table"><thead><tr><th>Student ID</th><th>Student name</th><th>Register number</th><th>Year</th><th>Department</th><th>Bus</th><th>Drop point name</th><th>Bus status</th><th>Action</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=e($r['student_id'])?></td><td><strong><?=e($r['student_name'])?></strong></td><td><?=e($r['reg_no'])?></td><td><?=e($r['year']??'Unassigned')?></td><td><?=e($r['dept']?:'Unassigned')?></td><td><?=e($r['bus_no']?:'Unassigned')?></td><td><?=e($r['drop_point']?:'Unassigned')?></td><td><?=badge(!empty($r['unavailable_reason']) || $r['bus_status']==='Not available'?'Not available':$r['bus_status'])?><?php if(!empty($r['unavailable_reason'])):?><small>Not available: <?=e($r['unavailable_reason']==='Others'?($r['unavailable_note']??'Others'):$r['unavailable_reason'])?></small><?php endif;?></td><td><button class="btn btn-outline-secondary btn-sm edit-student" data-student="<?=e(json_encode($r,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT))?>" data-bs-toggle="modal" data-bs-target="#studentModal">Edit</button></td></tr><?php endforeach;?></tbody></table></div><?php if(!$rows)echo '<div class="empty-state"><i class="bi bi-people"></i><h3 class="heading-6">'.($filtered?'No matching students':'Your directory starts here').'</h3><p>'.($filtered?'Try another search or reset the filters.':'Synchronize eligible students, then assign their buses and drop points.').'</p></div>';pager($total,$page,array_merge(['action'=>$card ? $origin : 'students','q'=>$search],$directoryContext,$filters));?><div class="report-bottom-actions"><button type="button" class="btn btn-primary" id="download-student-directory"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Download PDF</button></div><p id="student-download-feedback" role="status" class="caption-2"></p><script type="application/json" id="student-download-data"><?=json_encode(['date'=>date('Y-m-d'),'kind'=>'students','rows'=>array_values($matching)],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)?></script></section>
        <dialog id="studentDetails" aria-labelledby="student-details-title">
            <div class="modal-content">
                <div class="modal-header"><h2 class="modal-title heading-5" id="student-details-title">Student details</h2>
                    <form method="dialog"><button type="submit" class="btn-close" aria-label="Close student details" autofocus></button></form></div>
                <div class="modal-body"><dl></dl></div>
                <div class="modal-footer"><form method="dialog"><button class="btn btn-outline-secondary">Close</button></form>
                    <button type="button" class="btn btn-primary" data-directory-edit>Edit</button></div>
            </div>
        </dialog>
        <div class="modal fade" id="studentModal" tabindex="-1" aria-labelledby="modalTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="?<?=e(http_build_query(['action'=>'update_student']+$cardContext))?>"><?php csrf_field();?><input type="hidden" name="student_id" id="edit-student_id"><div class="modal-header"><h2 class="modal-title heading-5" id="modalTitle">Edit transport details</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><p id="edit-name"></p><label class="form-label" for="edit-bus_no">Bus number</label><select class="form-select" id="edit-bus_no" name="bus_no" data-routes="<?=e(json_encode($routePoints,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT))?>"><option value="">Unassigned</option><?php foreach($buses as $bus):?><option value="<?=e($bus)?>"><?=e($bus)?></option><?php endforeach;?></select><label class="form-label" for="edit-drop_point">Drop point name</label><select class="form-select" id="edit-drop_point" name="drop_point"><option value="">Select a bus first</option></select><p class="caption-2" id="route-help">Transport details can be edited in every bus status.</p><?php foreach(['bus_status'=>'Bus status'] as $field=>$label):?><label class="form-label" for="edit-<?=$field?>"><?=$label?></label><select class="form-select" id="edit-<?=$field?>" name="<?=$field?>"><option>Active</option><option>Inactive</option></select><?php endforeach;?><div class="mt-3"><input type="hidden" name="not_available" id="edit-not_available" value="0"><button type="button" id="unavailable-toggle" class="btn btn-outline-secondary" aria-pressed="false" aria-controls="unavailable-fields">Not available</button><div id="unavailable-fields" hidden><label class="form-label" for="edit-unavailable_reason">Reason</label><select class="form-select" name="unavailable_reason" id="edit-unavailable_reason"><option value="">Choose a reason</option><option>Final semester</option><option>Own vehicle</option><option>Others</option></select><div id="unavailable-note-wrap" hidden><label class="form-label" for="edit-unavailable_note">Specify the reason</label><textarea class="form-control" name="unavailable_note" id="edit-unavailable_note" maxlength="300" rows="3"></textarea></div></div></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save changes</button></div></form></div></div>
    <?php } }
} catch(Throwable $ex) { if(!$error)echo '<div class="alert alert-danger">'.e(safe_error($ex)).'</div>'; }
page_end(in_array($action,['reports','export','students','dashboard','update_student'],true));


function admin_transport_list(array $appData, string $card, string $title, array $context): void {
    $drops = $card === 'active_drops';
    $status = $card === 'inactive_buses' ? 'Inactive' : 'Active';
    $busMap = [];
    foreach ($appData['buses'] as $b) {
        if (!empty($b['bus_no'])) $busMap[$b['bus_no']] = $b;
    }
    $groups = [];
    foreach ($appData['students'] as $s) {
        if (($s['bus_status'] ?? '') !== $status) continue;
        if ($drops) {
            $item = trim((string)($s['drop_point'] ?? ''));
            if ($item === '') continue;
            if (!isset($groups[$item])) $groups[$item] = ['item' => $item, 'students' => 0, 'buses' => []];
            $groups[$item]['students']++;
            $busNo = (string)($s['bus_no'] ?? '');
            if ($busNo !== '') $groups[$item]['buses'][$busNo] = true;
        } else {
            $item = (string)($s['bus_no'] ?? '');
            if ($item === '') continue;
            if (!isset($groups[$item])) {
                $b = $busMap[$item] ?? null;
                $groups[$item] = [
                    'item' => $item,
                    'registered_bus' => $b['bus_no'] ?? null,
                    'driver_name' => $b['driver_name'] ?? null,
                    'driver_phone' => $b['driver_phone'] ?? null,
                    'students' => 0,
                ];
            }
            $groups[$item]['students']++;
        }
    }
    ksort($groups, SORT_STRING);
    $rows = array_values(array_map(function ($g) use ($drops) {
        if ($drops) $g['bus_count'] = count($g['buses']);
        return $g;
    }, $groups));
    ?>
    <section class="panel admin-card-list" id="admin-card-list" tabindex="-1" aria-labelledby="admin-card-heading">
        <div class="section-title"><h2 class="heading-5" id="admin-card-heading"><?=e($title)?></h2>
            <a class="btn btn-outline-secondary" href="?action=<?=e($context['origin'])?>#admin-summary">Close list</a>
        </div>
        <?php if (!$rows): ?><p class="empty-state">No matching assignments.</p>
        <?php else: ?><div class="table-responsive"><table class="table">
            <thead><tr><th><?=$drops?'Drop point':'Bus'?></th>
                <?php if ($drops): ?><th>Buses</th><?php else: ?><th>Driver</th><th>Phone</th><?php endif; ?>
                <th><?=$status?> students</th><th>Actions</th></tr></thead>
            <tbody><?php foreach ($rows as $row): ?>
                <tr><th scope="row"><?=e($row['item'])?></th>
                    <?php if ($drops): ?><td><?=e((string)$row['bus_count'])?></td>
                    <?php else: ?><td><?=e($row['driver_name'] ?: 'Unassigned')?></td><td><?=e($row['driver_phone'] ?: '—')?></td><?php endif; ?>
                    <td><?=e((string)$row['students'])?></td>
                    <td><a class="btn btn-outline-secondary btn-sm" href="?<?=e(http_build_query(['action'=>$context['origin'],'assignment'=>$row['item']] + $context))?>#admin-card-list">Manage students</a>
                        <?php if (!$drops && $row['registered_bus'] !== null): ?>
                        <a class="btn btn-outline-secondary btn-sm" href="?<?=e(http_build_query(['action'=>'add_bus','bus'=>$row['registered_bus']] + $context))?>">Edit bus</a>
                        <?php endif; ?></td></tr>
            <?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
    <?php
}

function render_faculty_management(PDO $local): void {
    $q=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,100):'';
    $erp=db(true);$params=['%'.$q.'%','%'.$q.'%'];
    $where="f_id LIKE ? OR CONCAT_WS(' ',f_fname,f_lname) LIKE ?";
    $total=(int)query($erp,"SELECT COUNT(*) FROM erp_faculty WHERE $where",$params)->fetchColumn();
    $page=max(1,min((int)($_GET['page']??1),max(1,(int)ceil($total/25))));$offset=($page-1)*25;
    $faculty=query($erp,"SELECT f_id,f_fname,f_lname,f_dept FROM erp_faculty WHERE $where ORDER BY f_fname,f_lname,f_id LIMIT 25 OFFSET $offset",$params)->fetchAll();
    $settings=[];foreach(query($local,'SELECT * FROM faculty_access')->fetchAll() as $setting) $settings[$setting['faculty_id']]=$setting;
    $buses=bus_options($local);
    
    ?><section class="panel"><h2 class="heading-5">Faculty directory</h2>
    <form class="toolbar auto-filter" method="get"><input type="hidden" name="action" value="faculty"><label class="search-field">Search faculty<input class="form-control" name="q" value="<?=e($q)?>" placeholder="Faculty name or ID"></label></form>
    <div class="table-responsive"><table class="table faculty-table"><thead><tr><th>Faculty ID</th><th>Name</th><th>Department</th><th>App access</th><th>Bus number</th><th>Action</th></tr></thead><tbody>
    <?php foreach($faculty as $index=>$f): $setting=$settings[$f['f_id']]??['access_enabled'=>1,'bus_no'=>null];$form='faculty-form-'.$index;?>
    <tr><td><?=e($f['f_id'])?></td><td><?=e(trim($f['f_fname'].' '.$f['f_lname']))?></td><td><?=e($f['f_dept'])?></td>
    <td><select class="form-select" name="access_enabled" form="<?=$form?>" aria-label="App access for <?=e($f['f_id'])?>"><option value="1" <?=$setting['access_enabled']?'selected':''?>>Enabled</option><option value="0" <?=!$setting['access_enabled']?'selected':''?>>Disabled</option></select></td>
    <td><select class="form-select" name="bus_no" form="<?=$form?>" aria-label="Bus number for <?=e($f['f_id'])?>"><option value="">Unassigned</option><?php foreach($buses as $bus):?><option value="<?=e($bus)?>" <?=$setting['bus_no']===$bus?'selected':''?>><?=e($bus)?></option><?php endforeach;?></select></td>
    <td><form id="<?=$form?>" method="post" action="admin.php?action=update_faculty"><?php csrf_field();?><input type="hidden" name="faculty_id" value="<?=e($f['f_id'])?>"><button class="btn btn-primary btn-sm">Save</button></form></td></tr>
    <?php endforeach;?></tbody></table></div><?php if(!$faculty):?><div class="empty-state"><h3 class="heading-6">No matching faculty</h3><p>Try another faculty name or ID.</p></div><?php endif;pager($total,$page,['action'=>'faculty','q'=>$q]);?></section><?php
}

function render_bus_management(PDO $local, array $cardContext, bool $directoryOnly=false): void {
    $edit=is_string($_GET['bus']??null)?$_GET['bus']:'';
    $appData=app_records($local,['buses','bus_drop_points','faculty_access']);
    $studentCounts=[];
    foreach(query($local,"SELECT bus_no,COUNT(*) total,SUM(bus_status='Active') active FROM students WHERE bus_no IS NOT NULL GROUP BY bus_no")->fetchAll() as $row){
        $studentCounts[(string)$row['bus_no']]=$row;
    }
    $busMap=[];foreach($appData['buses'] as $row)$busMap[(string)$row['bus_no']]=$row;
    $dropsByBus=[];
    $dropRows=$appData['bus_drop_points'];
    usort($dropRows,fn($a,$b)=>strcmp((string)($a['bus_no']??''),(string)($b['bus_no']??''))?:((int)($a['position']??0)<=>(int)($b['position']??0)));
    foreach($dropRows as $row)$dropsByBus[(string)$row['bus_no']][]=$row['drop_point'];
    $staffByBus=[];
    foreach($appData['faculty_access'] as $row){if(!empty($row['bus_no']))$staffByBus[(string)$row['bus_no']][]=(string)$row['faculty_id'];}
    foreach($staffByBus as &$ids)sort($ids,SORT_STRING);unset($ids);

    $bus=$edit!==''?($busMap[$edit]??false):false;
    if($edit!=='' && !$bus) throw new RuntimeException('Bus not found.');
    $points=$bus?($dropsByBus[$edit]??[]):[];
    if($_SERVER['REQUEST_METHOD']==='POST') { $bus=['bus_no'=>is_string($_POST['bus_no']??null)?$_POST['bus_no']:'','driver_name'=>is_string($_POST['driver_name']??null)?$_POST['driver_name']:'','driver_phone'=>is_string($_POST['driver_phone']??null)?$_POST['driver_phone']:''];$edit=is_string($_POST['original_bus']??null)?$_POST['original_bus']:'';$points=is_array($_POST['drop_points']??null)?array_values(array_filter($_POST['drop_points'],'is_string')):[]; }
    $faculty=db(true)->query('SELECT f_id,f_fname,f_lname FROM erp_faculty ORDER BY f_fname,f_lname,f_id')->fetchAll();
    $names=[];foreach($faculty as $f)$names[$f['f_id']]=trim($f['f_fname'].' '.$f['f_lname']);
    $selectedStaff=$edit!==''?($staffByBus[$edit]??[]):[];
    if($_SERVER['REQUEST_METHOD']==='POST')$selectedStaff=is_array($_POST['staff_ids']??null)?array_values(array_filter($_POST['staff_ids'],'is_string')):[];
    $points=array_slice($points?:[''],0,20);$selectedStaff=$selectedStaff?:[''];
    ?><?php if(!$directoryOnly):?><section class="panel"><h2 class="heading-5"><?=$edit!==''?'Edit bus details':'Add a bus'?></h2><form method="post" action="?<?=e(http_build_query(['action'=>'add_bus']+$cardContext))?>"><?php csrf_field();?><input type="hidden" name="original_bus" value="<?=e($edit)?>">
    <div class="bus-form-grid"><label>Bus number<input class="form-control" name="bus_no" maxlength="50" required value="<?=e($bus['bus_no']??'')?>"></label><label>Driver name<input class="form-control" name="driver_name" maxlength="150" required value="<?=e($bus['driver_name']??'')?>"></label><label>Driver phone number<input class="form-control" type="tel" name="driver_phone" maxlength="25" required value="<?=e($bus['driver_phone']??'')?>"></label></div>
    <h3 class="heading-6 mt-4">Drop points</h3><p class="caption-2">Add stops one at a time in route order, up to 20 points.</p>
    <div id="drop-point-list" class="repeat-list" data-max="20"><?php foreach($points as $i=>$point):?><div class="repeat-row"><label><span class="row-label">Drop point <?=$i+1?></span><input class="form-control" name="drop_points[]" maxlength="150" value="<?=e($point)?>" required></label><button type="button" class="btn btn-outline-secondary remove-row">Remove</button></div><?php endforeach;?></div><button type="button" class="btn btn-outline-secondary mt-3 add-row" data-list="drop-point-list">Add another drop point</button>
    <h3 class="heading-6 mt-4">Staff in charge</h3>
    <div id="staff-incharge-list" class="repeat-list" data-max="<?=max(1,count($faculty))?>"><?php foreach($selectedStaff as $i=>$staffId):?><div class="repeat-row"><label><span class="row-label">Staff in charge <?=$i+1?></span><select class="form-select" name="staff_ids[]"><option value="">Select faculty</option><?php foreach($faculty as $f):?><option value="<?=e($f['f_id'])?>" <?=$staffId===$f['f_id']?'selected':''?>><?=e(trim($f['f_fname'].' '.$f['f_lname']).' ('.$f['f_id'].')')?></option><?php endforeach;?></select></label><button type="button" class="btn btn-outline-secondary remove-row">Remove</button></div><?php endforeach;?></div><button type="button" class="btn btn-outline-secondary mt-3 add-row" data-list="staff-incharge-list">Add another staff member</button>
    <div class="toolbar mt-4"><button class="btn btn-primary">Save bus</button><?php if($edit!==''):?><a class="btn btn-outline-secondary" href="<?=e($cardContext ? '?'.http_build_query(['action'=>$cardContext['origin']]+$cardContext).'#admin-card-list' : 'admin.php?action=add_bus')?>">Cancel editing</a><?php endif;?></div></form></section>
    <?php endif;?>
    <section class="panel"><div class="section-title"><h2 class="heading-5">Bus directory</h2><a class="btn btn-primary" href="admin.php?action=add_bus"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add bus</a></div>
    <?php $buses=$appData['buses'];usort($buses,fn($a,$b)=>strcmp((string)($a['bus_no']??''),(string)($b['bus_no']??''))); ?>
    <div class="table-responsive"><table class="table bus-directory-table"><thead><tr><th>Bus</th><th>Driver</th><th>Phone</th><th>Drop points</th><th>Staff in charge</th><th>Assigned students</th><th>Action</th></tr></thead><tbody><?php foreach($buses as $b):$drops=$dropsByBus[(string)$b['bus_no']]??[];$staff=$staffByBus[(string)$b['bus_no']]??[];?><tr><td>
        <span class="bus-number"><?=e($b['bus_no'])?></span>
        <details class="bus-disclosure"><summary>Bus: <?=e($b['bus_no'])?></summary></details>
    </td><td><?=e($b['driver_name']?:'Not entered')?></td><td><?php if(trim((string)$b['driver_phone'])!==''):?><a href="tel:<?=e(preg_replace('/[^+0-9]/','',$b['driver_phone']))?>" aria-label="Call <?=e($b['driver_name']?:'driver')?>"><?=e($b['driver_phone'])?></a><?php else:?>Not entered<?php endif;?></td><td><?=e(implode(' → ',$drops)?:'Not entered')?></td><td><strong><?=count($staff)?> staff</strong><small><?=e(implode(', ',array_map(fn($id)=>($names[$id]??'Faculty').' ('.$id.')',$staff))?:'Unassigned')?></small></td><td><strong><?=(int)($studentCounts[(string)$b['bus_no']]['total']??0)?> students</strong><small><?=(int)($studentCounts[(string)$b['bus_no']]['active']??0)?> active</small></td><td><a class="btn btn-outline-secondary btn-sm" href="admin.php?<?=e(http_build_query(['action'=>'add_bus','bus'=>$b['bus_no']]))?>">Edit</a></td></tr><?php endforeach;?></tbody></table></div><?php if(!$buses):?><p class="empty-state">No buses yet. Add your first bus above.</p><?php endif;?></section><?php
}
