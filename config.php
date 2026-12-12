<?php
declare(strict_types=1);
if (is_file(__DIR__.'/.env')) {
    foreach (file(__DIR__.'/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $k = trim($parts[0]);
            $v = trim($parts[1], " \t\n\r\0\x0B\"'");
            if (getenv($k) === false) {
                putenv("$k=$v");
                $_ENV[$k] = $v;
                $_SERVER[$k] = $v;
            }
        }
    }
}
define('ADMIN_USERNAME', getenv('ADMIN_USERNAME') ?: 'busadmin@123');
define('ADMIN_PASSWORD_HASH', getenv('ADMIN_PASSWORD_HASH') ?: ((is_file(__DIR__.'/.admin-private.ini') ? parse_ini_file(__DIR__.'/.admin-private.ini') : [])['password_hash'] ?? ''));
if(PHP_SAPI!=='cli' && is_file(__DIR__.'/database/migration.lock')) { http_response_code(503); header('Retry-After: 120'); exit('Database migration in progress. Please refresh in a few minutes.'); }

// Credentials are loaded from environment variables (set in Vercel dashboard).
// Never hardcode secrets here — this file is committed to the repository.
define('TIDB_DB', [
    'host'    => (getenv('TIDB_HOST')    ?: 'gateway01.ap-northeast-1.prod.aws.tidbcloud.com'),
    'port'    => (int)(getenv('TIDB_PORT') ?: 4000),
    'user'    => (getenv('TIDB_USER')    ?: ''),
    'password'=> (getenv('TIDB_PASSWORD')?: ''),
    'ssl_ca'  => __DIR__.'/certs/isrgrootx1.pem',
]);
define('APP_DB', TIDB_DB + ['name' => (getenv('TIDB_DB_NAME') ?: 'bus_system')]);
define('ERP_DB', TIDB_DB + ['name' => (getenv('TIDB_DB_NAME') ?: 'bus_system')]);

// Set a random 32+ character secret temporarily, create the admin, then clear it.
define('SETUP_TOKEN', (getenv('SETUP_TOKEN') ?: ''));
// Fill these ONLY after inspecting the actual schema and existing authentication code.
const FACULTY_USERNAME_COLUMN = 'f_id';
const FACULTY_PASSWORD_COLUMN = 'f_spin';
// Supported explicit formats: password_hash, md5, sha256, plaintext. Never auto-detect legacy formats.
const FACULTY_PASSWORD_FORMAT = '';
// Optional verified class mapping. All three must be set together; otherwise year is NULL.
const CLASS_TABLE = 'erp_class';
const CLASS_ID_COLUMN = 'cls_id';
const CLASS_YEAR_COLUMN = 'cls_sem';
// The imported class field contains semesters, not class IDs or calendar years.
const CLASS_YEAR_IS_SEMESTER = true;

date_default_timezone_set('Asia/Kolkata');
ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
// Vercel serverless functions use /tmp for writable storage
if (!is_writable(ini_get('session.save_path') ?: '')) {
    ini_set('session.save_path', sys_get_temp_dir());
}
// Shared sessions survive cold starts and requests handled by different Vercel instances.
class CloudSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private array $snapshot = [];
    private function key(string $id): string { return hash('sha256',$id); }
    public function open(string $path,string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false {
        $row=raw_query(db(),"SELECT payload FROM Attence WHERE record_type='sessions' AND record_key=?",[$this->key($id)])->fetchColumn();
        if(!$row)return ''; $data=json_decode($row,true,512,JSON_THROW_ON_ERROR);
        $expires=(int)($data['expires']??0);
        if($expires<=time())return '';
        $decoded=base64_decode($data['data']??'',true)?: '';
        $this->snapshot[$id]=['hash'=>hash('sha256',$decoded),'expires'=>$expires];
        return $decoded;
    }
    public function write(string $id,string $data): bool {
        $snap=$this->snapshot[$id]??null;
        // Skip redundant DB write on read-only requests when session data is unchanged and TTL is still >25 min.
        if($snap!==null && $snap['hash']===hash('sha256',$data) && $snap['expires']>time()+1500) return true;
        $expires=time()+1800;
        raw_query(db(),"INSERT INTO Attence(record_type,record_key,payload) VALUES ('sessions',?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)",[$this->key($id),json_encode(['data'=>base64_encode($data),'expires'=>$expires],JSON_THROW_ON_ERROR)]);
        $this->snapshot[$id]=['hash'=>hash('sha256',$data),'expires'=>$expires];
        return true;
    }
    public function destroy(string $id): bool { unset($this->snapshot[$id]); raw_query(db(),"DELETE FROM Attence WHERE record_type='sessions' AND record_key=?",[$this->key($id)]);return true; }
    public function gc(int $max_lifetime): int|false { return raw_query(db(),"DELETE FROM Attence WHERE record_type='sessions' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.expires')) AS UNSIGNED) < ?",[time()])->rowCount(); }
    public function validateId(string $id): bool { return $this->read($id)!==''; }
    public function updateTimestamp(string $id,string $data): bool { return $this->write($id,$data); }
}
if(getenv('VERCEL')==='1')session_set_save_handler(new CloudSessionHandler(),true);
session_name('bus_attendance_session');
session_set_cookie_params(['httponly'=>true,'secure'=>getenv('VERCEL')==='1' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),'samesite'=>'Lax','path'=>'/']);
try {
    session_start();
} catch (Throwable $ex) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Service unavailable: '.safe_error($ex));
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com; script-src 'self' https://cdn.jsdelivr.net; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");

function e($value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $url): void { header('Location: '.$url, true, 303); exit; }
function db(bool $ERP = false): PDO {
    static $connections = [];
    $key = $ERP ? 'ERP' : 'app';
    if (isset($connections[$key])) return $connections[$key];
    // Reuse the single TLS connection when application and ERP tables live in the same database.
    if ($ERP && APP_DB === ERP_DB) {
        $pdo = db(false);
        $GLOBALS['erp_pdo'] = $pdo;
        return $connections['ERP'] = $pdo;
    }
    $c = $ERP ? ERP_DB : APP_DB;
    $remote = !in_array($c['host'], ['127.0.0.1','localhost','::1'], true);
    if ($remote && ($c['user'] === '' || $c['password'] === '')) throw new RuntimeException('TiDB credentials (TIDB_USER / TIDB_PASSWORD) are not configured in environment variables.');
    if ($ERP && $c['user'] === '') throw new RuntimeException('ERP credentials are not configured. Update config.php.');
    $initAttr = defined('Pdo\\Mysql::ATTR_INIT_COMMAND') ? Pdo\Mysql::ATTR_INIT_COMMAND : PDO::MYSQL_ATTR_INIT_COMMAND;
    $options = [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>true,
        PDO::ATTR_TIMEOUT=>5,
        $initAttr=>"SET time_zone = '+05:30'",
    ];
    if ($remote) {
        if ($c['ssl_ca'] === '' || !is_file($c['ssl_ca'])) throw new RuntimeException('Configure a valid ERP TLS CA certificate in config.php. Remote MySQL access and verified TLS are required.');
        $sslCaAttr = defined('Pdo\\Mysql::ATTR_SSL_CA') ? Pdo\Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA;
        $sslVerifyAttr = defined('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT') ? Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT : PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT;
        $options[PDO::ATTR_PERSISTENT] = __DIR__.':'.$key;
        $options[$sslCaAttr] = $c['ssl_ca'];
        $options[$sslVerifyAttr] = true;
    }
    try {
        $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4",$c['user'],$c['password'],$options);
        if ($remote && $pdo->inTransaction()) $pdo->rollBack();
        // TiDB does not enforce SESSION TRANSACTION READ ONLY; guard reference queries below.
        if($ERP) $GLOBALS['erp_pdo']=$pdo;
        else $GLOBALS['app_pdo']=$pdo;
        return $connections[$key] = $pdo;
    } catch (PDOException $ex) {
        throw new RuntimeException($ERP ? 'TiDB reference connection unavailable. Check connectivity and ERP_DB configuration.' : 'TiDB application database unavailable. Check connectivity and APP_DB configuration. No local fallback is used.');
    }
}
// Department codes supplied by the college; digits 7-9 of a 12-digit register number.
function student_department(string $register, ?string $year): string {
    $codes=['243'=>'AI & DS','104'=>'CSE','105'=>'EEE','106'=>'ECE','114'=>'MECH','103'=>'CIVIL',
            '631'=>'MBA','405'=>'M.E. CSE','401'=>'M.E. AE','411'=>'M.E. PSE'];
    $register=trim($register);
    if(!preg_match('/^[0-9]{12}$/D',$register)) return '';
    $code=substr($register,6,3);
    if(!isset($codes[$code])) return '';
    if($year==='1' && in_array($code,['243','104','105','106','114','103'],true)) return 'H&S';
    return $codes[$code];
}
function academic_year($value): ?string {
    if ($value === null) return null;
    $value = trim((string)$value);
    if (!CLASS_YEAR_IS_SEMESTER) return $value !== '' ? $value : null;
    if (!preg_match('/^([1-8])(?:[A-Za-z])?$/D', $value, $match)) return null;
    return (string)(int)ceil((int)$match[1] / 2);
}
// Four-table cloud model: all mutable app entities are typed JSON records in Attence.
const APP_FIELDS = [
 'students'=>['student_id','reg_no','student_name','year','dept','bus_no','drop_point','drop_point_status','bus_status','unavailable_reason','unavailable_note'],
 'attendance'=>['id','student_id','attendance_date','attendance_status','staff_user_id','evening_status','evening_staff_user_id','evening_manual'],
 'admins'=>['id','username','password_hash'], 'buses'=>['bus_no','driver_name','driver_phone'],
 'faculty_access'=>['faculty_id','access_enabled','bus_no'],
 'bus_drop_points'=>['bus_no','position','drop_point'],
 'login_attempts'=>['attempt_key','attempts','window_start']
];
function evening_attendance_open(string $date, ?DateTimeImmutable $now=null): bool {
    $zone=new DateTimeZone('Asia/Kolkata');
    $now=$now??new DateTimeImmutable('now',$zone);
    return $now >= new DateTimeImmutable($date.' 16:00:00',$zone);
}
function attendance_period(): string { $report=in_array($_GET['action']??'',['reports','history','export','pdf_data'],true) && ($_SERVER['REQUEST_METHOD']??'GET')!=='POST';$value=$_POST['period']??$_GET['period']??($report?'All':'Morning');if($report && $value==='All')return 'All';return $value==='Evening'?'Evening':'Morning'; }
function attendance_period_field(bool $all=false): void { echo '<label>Session<select class="form-select" name="period">';foreach($all?['All','Morning','Evening']:['Morning','Evening'] as $value)echo '<option'.(attendance_period()===$value?' selected':'').'>'.$value.'</option>';echo '</select></label>'; }
function evening_value_sql(string $field): string {
    $morning=$field==='evening_status'?'attendance_status':'staff_user_id';
    return "CASE WHEN COALESCE(".json_field('evening_manual').",'false') IN ('true','1') THEN ".json_field($field)." WHEN CONCAT(".json_field('attendance_date').",' 16:00:00') <= DATE_FORMAT(UTC_TIMESTAMP()+INTERVAL 330 MINUTE,'%Y-%m-%d %H:%i:%s') THEN ".json_field($morning)." ELSE NULL END";
}
function record_key(string $type,array $row): string {
    $fields=['students'=>['student_id'],'attendance'=>['student_id','attendance_date'],'admins'=>['id'],'buses'=>['bus_no'],'faculty_access'=>['faculty_id'],'bus_drop_points'=>['bus_no','position'],'login_attempts'=>['attempt_key']];
    if(!isset($fields[$type]))throw new RuntimeException('Unknown application record type.');
    return hash('sha256',json_encode(array_map(fn($f)=>(string)$row[$f],$fields[$type]),JSON_THROW_ON_ERROR));
}
function raw_query(PDO $pdo,string $sql,array $params=[]): PDOStatement { if (!$params) return $pdo->query($sql); $st=$pdo->prepare($sql);$st->execute($params);return $st; }
function json_field(string $field): string {
    if(!preg_match('/^[a-z_]+$/D',$field))throw new RuntimeException('Invalid record field.');
    return "CASE WHEN JSON_TYPE(JSON_EXTRACT(payload,'$.".$field."'))='NULL' THEN NULL ELSE JSON_UNQUOTE(JSON_EXTRACT(payload,'$.".$field."')) END";
}
function store_put(PDO $pdo,string $type,array $row,?array $update=null): PDOStatement {
    $sql='INSERT INTO Attence (record_type,record_key,payload) VALUES (?,?,?)';
    $params=[$type,record_key($type,$row),json_encode($row,JSON_THROW_ON_ERROR)];
    if($update!==null) {
        $parts=[];foreach($update as $field){$parts[]="'$.".$field."',CAST(? AS JSON)";$params[]=json_encode($row[$field],JSON_THROW_ON_ERROR);}
        $sql.=' ON DUPLICATE KEY UPDATE payload=JSON_SET(payload,'.implode(',',$parts).')';
    }
    return raw_query($pdo,$sql,$params);
}
function store_put_batch(PDO $pdo,string $type,array $rows,?array $update=null,int $chunkSize=100): void {
    if(!$rows) return;
    $suffix='';
    if($update!==null && $update!==[]) {
        $parts=[];
        foreach($update as $field) {
            if(!preg_match('/^[a-z_]+$/D',$field)) throw new RuntimeException('Invalid record field.');
            $parts[]="'$.".$field."',JSON_EXTRACT(VALUES(payload),'$.".$field."')";
        }
        $suffix=' ON DUPLICATE KEY UPDATE payload=JSON_SET(payload,'.implode(',',$parts).')';
    }
    foreach(array_chunk($rows,$chunkSize) as $chunk) {
        $placeholders=[];$params=[];
        foreach($chunk as $row) {
            $placeholders[]='(?,?,?)';
            $params[]=$type;
            $params[]=record_key($type,$row);
            $params[]=json_encode($row,JSON_THROW_ON_ERROR);
        }
        raw_query($pdo,'INSERT INTO Attence (record_type,record_key,payload) VALUES '.implode(',',$placeholders).$suffix,$params);
    }
}
function app_records(PDO $pdo,array $types): array {
    $types=array_values(array_unique($types));
    $grouped=array_fill_keys($types,[]);
    if(!$types) return $grouped;
    $marks=implode(',',array_fill(0,count($types),'?'));
    $rows=raw_query($pdo,"SELECT record_type,payload FROM Attence WHERE record_type IN ($marks)",$types)->fetchAll();
    foreach($rows as $row) {
        $type=$row['record_type'];
        $item=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
        if(isset(APP_FIELDS[$type])) {
            foreach(APP_FIELDS[$type] as $field) {
                if(!array_key_exists($field,$item)) $item[$field]=null;
            }
        }
        $grouped[$type][]=$item;
    }
    return $grouped;
}
function store_update(PDO $pdo,string $type,array $key,array $patch): PDOStatement {
    $parts=[];$params=[];foreach($patch as $field=>$value){$parts[]="'$.".$field."',CAST(? AS JSON)";$params[]=json_encode($value,JSON_THROW_ON_ERROR);}
    $params[]=$type;$params[]=record_key($type,$key);
    return raw_query($pdo,'UPDATE Attence SET payload=JSON_SET(payload,'.implode(',',$parts).') WHERE record_type=? AND record_key=?',$params);
}
function store_delete(PDO $pdo,string $type,string $field,$value): PDOStatement {
    return raw_query($pdo,'DELETE FROM Attence WHERE record_type=? AND ('.json_field($field).')=?',[$type,$value]);
}
function record_login_attempt(PDO $pdo,string $key): void {
    $window=json_field('window_start');$attempts=json_field('attempts');
    $expired="(($window)<DATE_FORMAT(NOW()-INTERVAL 15 MINUTE,'%Y-%m-%d %H:%i:%s'))";
    raw_query($pdo,"INSERT INTO Attence (record_type,record_key,payload) VALUES ('login_attempts',?,JSON_OBJECT('attempt_key',?,'attempts',1,'window_start',DATE_FORMAT(NOW(),'%Y-%m-%d %H:%i:%s'))) ON DUPLICATE KEY UPDATE payload=JSON_SET(payload,'$.attempts',IF($expired,1,CAST(($attempts) AS UNSIGNED)+1),'$.window_start',IF($expired,DATE_FORMAT(NOW(),'%Y-%m-%d %H:%i:%s'),($window)))",[record_key('login_attempts',['attempt_key'=>$key]),$key]);
}
function query(PDO $pdo, string $sql, array $params=[]): PDOStatement {
    $tables=implode('|',array_keys(APP_FIELDS));
    $isAppSql=(bool)preg_match('/\b(FROM|JOIN)\s+('.$tables.')\b/i',$sql);
    if ($pdo === ($GLOBALS['erp_pdo'] ?? null) && !$isAppSql && !preg_match('/^(SELECT|SHOW)\b/i', trim($sql))) throw new RuntimeException('ERP reference data is read-only.');
    if($pdo===($GLOBALS['app_pdo']??null) && ($isAppSql || $pdo!==($GLOBALS['erp_pdo']??null))) {
        if(!preg_match('/^SELECT\b/i',trim($sql)))throw new RuntimeException('Use typed storage helpers for application writes.');
        if($isAppSql) {
            if(stripos($sql,'FOR UPDATE')!==false && preg_match('/FROM students WHERE student_id=\?/i',$sql)) {
                raw_query($pdo,"SELECT record_id FROM Attence WHERE record_type='students' AND record_key=? FOR UPDATE",[record_key('students',['student_id'=>$params[0]])]);
                $sql=str_ireplace('FOR UPDATE','',$sql);
            }
            $sql=preg_replace_callback('/\b(FROM|JOIN)\s+('.$tables.')\b(?:\s+(?:AS\s+)?(?!WHERE\b|LEFT\b|RIGHT\b|INNER\b|JOIN\b|ORDER\b|GROUP\b|LIMIT\b|FOR\b|ON\b|HAVING\b|UNION\b)([a-zA-Z_]\w*))?/i',function($m){
                $type=strtolower($m[2]);$selects=[];
                $periods=[attendance_period()];
                foreach($periods as $period){$columns=[];
                    foreach(APP_FIELDS[$type] as $field){$expr=($type==='attendance' && in_array($field,['evening_status','evening_staff_user_id'],true))?evening_value_sql($field):json_field($field);if($type==='attendance' && $period==='Evening'){if($field==='attendance_status')$expr=evening_value_sql('evening_status');if($field==='staff_user_id')$expr=evening_value_sql('evening_staff_user_id');}if($field==='id'&&$type==='attendance')$expr="COALESCE(($expr),record_id)";if(in_array($field,['id','position','attempts','access_enabled'],true))$expr="CAST(($expr) AS SIGNED)";$columns[]=$expr.' AS `'.$field.'`';}
                    if($type==='attendance')$columns[]="'".$period."' AS attendance_session";
                    $selects[]='SELECT '.implode(',',$columns)." FROM Attence WHERE record_type='".$type."'";
                }
                return $m[1].' ('.implode(' UNION ALL ',$selects).') AS '.($m[3]??$type);
            },$sql);
        }
    }
    return raw_query($pdo,$sql,$params);
}
function report_staff_names(array $rows): array {
    $ids=array_values(array_unique(array_filter(array_merge(array_column($rows,'staff_user_id'),array_column($rows,'evening_staff_user_id')))));
    $names=[];
    if($ids){$marks=implode(',',array_fill(0,count($ids),'?'));foreach(query(db(true),"SELECT f_id,f_fname,f_lname FROM erp_faculty WHERE f_id IN ($marks)",$ids)->fetchAll() as $f)$names[(string)$f['f_id']]=trim(($f['f_fname']??'').' '.($f['f_lname']??''));}
    foreach($rows as &$row){$row['staff_name']=$names[(string)($row['staff_user_id']??'')]??'Not recorded';$row['evening_staff_name']=$names[(string)($row['evening_staff_user_id']??'')]??'Not recorded';}unset($row);return $rows;
}
function notification_rows(PDO $pdo): array {
    $scope='';$params=[];
    if(($_SESSION['role']??'')==='staff'){
        $bus=query($pdo,'SELECT bus_no FROM faculty_access WHERE faculty_id=?',[$_SESSION['user_id']])->fetchColumn();
        $scope=" AND (COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.audience')),'General')='General' OR (JSON_UNQUOTE(JSON_EXTRACT(payload,'$.audience'))='Specific' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.bus_no'))=?))";$params[]=$bus?:null;
    }
    $rows=raw_query($pdo,"SELECT record_key,payload FROM Attence WHERE record_type='notifications' $scope ORDER BY JSON_UNQUOTE(JSON_EXTRACT(payload,'$.updated_at')) DESC,record_id DESC LIMIT 50",$params)->fetchAll();
    return array_map(function($r){$v=json_decode($r['payload'],true,512,JSON_THROW_ON_ERROR);$v['key']=$r['record_key'];return $v;},$rows);
}
function notifications_route(string $role): void {
    $action=$_GET['action']??'';
    if(!in_array($action,['notifications','notification_feed','notification_save','notification_ack'],true))return;
    if($action==='notification_ack'){check_post();$_SESSION['notification_seen']=input('token',100);header('Content-Type: application/json');echo '{}';exit;}
    if($action==='notification_feed'){
        header('Content-Type: application/json');header('Cache-Control: no-store');
        try{
            $pdo=db();$rows=notification_rows($pdo);$latest=$rows[0]??null;$fresh=false;
            if($latest && $role==='staff'){
                $key=hash('sha256',json_encode([(string)$_SESSION['user_id'],$latest['key']],JSON_THROW_ON_ERROR));
                $receipt=json_encode(['faculty_id'=>(string)$_SESSION['user_id'],'notification_key'=>$latest['key'],'seen_at'=>gmdate('Y-m-d H:i:s')],JSON_THROW_ON_ERROR);
                $fresh=raw_query($pdo,"INSERT IGNORE INTO Attence(record_type,record_key,payload) VALUES ('notification_receipts',?,?)",[$key,$receipt])->rowCount()===1;
            }
            echo json_encode(['notification'=>$fresh?$latest:null],JSON_THROW_ON_ERROR);
        }catch(Throwable $ex){http_response_code(503);echo json_encode(['error'=>'Notifications are temporarily unavailable.']);}exit;
    }
    $error='';$edit=null;$rows=[];
    try{
        $pdo=db();
        if($action==='notification_save'){
            if($role!=='admin'){http_response_code(403);exit('Only administrators can publish notifications.');}
            check_post();$title='Admin notification';$message=input('message',2000);$key=input('notification_key',64,false);
            $audience=input('audience',20);if(!in_array($audience,['General','Specific'],true))throw new RuntimeException('Choose General or Specific.');
            $targetBus=$audience==='Specific'?input('target_bus',50):null;if($targetBus!==null)validate_bus($pdo,$targetBus);
            $now=gmdate('Y-m-d H:i:s');$created=$now;
            if($key!==''){
                if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new RuntimeException('Invalid notification.');
                $old=raw_query($pdo,"SELECT payload FROM Attence WHERE record_type='notifications' AND record_key=?",[$key])->fetchColumn();
                if(!$old)throw new RuntimeException('Notification not found.');$created=json_decode($old,true)['created_at'];
            }
            $data=['title'=>$title,'message'=>$message,'audience'=>$audience,'bus_no'=>$targetBus,'created_at'=>$created,'updated_at'=>$now,'revision'=>bin2hex(random_bytes(16))];
            if($key===''){raw_query($pdo,"INSERT INTO Attence(record_type,record_key,payload) VALUES ('notifications',?,?)",[bin2hex(random_bytes(32)),json_encode($data,JSON_THROW_ON_ERROR)]);}
            else raw_query($pdo,"UPDATE Attence SET payload=? WHERE record_type='notifications' AND record_key=?",[json_encode($data,JSON_THROW_ON_ERROR),$key]);
            flash('Notification published to staff.');go('admin.php?action=notifications');
        }
        $rows=notification_rows($pdo);
        foreach($rows as $row)if($role==='admin' && ($_GET['edit']??'')===$row['key'])$edit=$row;
        if($rows)$_SESSION['notification_seen']=$rows[0]['key'].':'.$rows[0]['revision'];
    }catch(Throwable $ex){$error=safe_error($ex);}
    page_start('Notifications',$role,'notifications');
    echo '<div class="notification-navigation"><a class="btn btn-outline-secondary" href="'.e($role).'.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to dashboard</a><span class="caption-2">Campus transport updates</span></div>';
    if($error)echo '<div class="alert alert-danger" role="alert">'.e($error).'</div>';
    if($role==='admin'){ ?>
    <section class="panel notification-compose"><h2 class="heading-5"><?=$edit?'Edit notification':'Send a notification'?></h2><form method="post" action="admin.php?action=notification_save"><?php csrf_field();?><input type="hidden" name="notification_key" value="<?=e($edit['key']??'')?>"><label class="form-label" for="notice-audience">Message type</label><select class="form-select" id="notice-audience" name="audience"><option value="General" <?=($edit['audience']??'General')==='General'?'selected':''?>>General</option><option value="Specific" <?=($edit['audience']??'')==='Specific'?'selected':''?>>Specific</option></select><div id="notice-bus-wrap" <?=($edit['audience']??'General')==='Specific'?'':'hidden'?>><label class="form-label" for="notice-bus">Bus number</label><select class="form-select" id="notice-bus" name="target_bus"><option value="">Select a bus</option><?php foreach(bus_options($pdo) as $bus):?><option value="<?=e($bus)?>" <?=($edit['bus_no']??'')===$bus?'selected':''?>>Bus <?=e($bus)?></option><?php endforeach;?></select></div><label class="form-label" for="notice-message">Message</label><textarea class="form-control" id="notice-message" name="message" maxlength="2000" rows="4" required><?=e($edit['message']??'')?></textarea><div class="notification-actions"><button class="btn btn-primary" type="submit"><i class="bi bi-send" aria-hidden="true"></i> <?=$edit?'Save and notify staff':'Send to staff'?></button><?php if($edit):?><a class="btn btn-outline-secondary" href="admin.php?action=notifications">Cancel</a><?php endif;?></div></form></section>
    <?php }
    echo '<section aria-label="Published notifications">';
    if(!$rows)echo '<div class="panel empty-state">No notifications yet.</div>';
    foreach($rows as $row){echo '<article class="panel notification-card"><div class="section-title"><div class="notification-card-heading"><span class="notification-card-icon"><i class="bi bi-bell" aria-hidden="true"></i></span><h2 class="heading-5">'.e(($row['audience']??'General')==='Specific'?'Bus '.($row['bus_no']??'').' notification':'General notification').'</h2></div>';if($role==='admin')echo '<a class="btn btn-outline-secondary btn-sm" href="admin.php?action=notifications&amp;edit='.e($row['key']).'">Edit</a>';echo '</div><p class="notification-message">'.e($row['message']).'</p><small class="caption-2 notification-time"><i class="bi bi-clock" aria-hidden="true"></i> Updated '.e(date('d-m-Y, h:i A',strtotime($row['updated_at'].' UTC'))).'</small></article>';}
    echo '</section>';page_end();exit;
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): void { echo '<input type="hidden" name="csrf" value="'.e(csrf()).'">'; }
function check_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Use the form to perform this action.'); }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf(), $_POST['csrf'])) { http_response_code(403); exit('Form expired. Reload the page and try again.'); }
}
function input(string $key, int $max=150, bool $required=true): string {
    $v=$_POST[$key] ?? ''; if (!is_string($v)) throw new RuntimeException('Invalid input.');
    $v=trim($v); if (($required && $v==='') || strlen($v)>$max) throw new RuntimeException('Check the length of '.$key.'.'); return $v;
}
function display_date(string $value): string { $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);return $date?$date->format('d-m-Y'):$value; }
function date_value($v): string {
    if (!is_string($v)) throw new RuntimeException('Invalid attendance date.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
    if (!$d || $d->format('Y-m-d') !== $v || $v < '2000-01-01' || $v > date('Y-m-d')) throw new RuntimeException('Choose a valid date from 2000 through today.');
    return $v;
}
function ident(string $s): string { if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$s)) throw new RuntimeException('ERP schema mapping is missing or invalid in config.php.'); return '`'.$s.'`'; }
function columns(PDO $pdo, string $table): array { return array_column($pdo->query('SHOW COLUMNS FROM '.ident($table))->fetchAll(),'Field'); }
function require_columns(PDO $pdo,string $table,array $required): void { if (array_diff($required,columns($pdo,$table))) throw new RuntimeException('Required columns were not found in '.$table.'. Inspect the schema and update config.php.'); }
function verify_faculty_password(string $password,string $stored): bool {
    switch (FACULTY_PASSWORD_FORMAT) {
        case 'password_hash': return password_verify($password,$stored);
        case 'md5': return hash_equals(strtolower($stored),md5($password));
        case 'sha256': return hash_equals(strtolower($stored),hash('sha256',$password));
        case 'plaintext': return hash_equals($stored,$password);
        default: throw new RuntimeException('Confirm the existing faculty password format and configure it in config.php.');
    }
}
function faculty_enabled(string $id): bool {
    $row=query(db(),'SELECT access_enabled FROM faculty_access WHERE faculty_id=?',[$id])->fetch();
    return !$row || (int)$row['access_enabled']===1;
}
function bus_options(PDO $pdo): array { return query($pdo,'SELECT bus_no FROM buses ORDER BY bus_no')->fetchAll(PDO::FETCH_COLUMN); }
function validate_bus(PDO $pdo,string $bus): void {
    if($bus!=='' && !query($pdo,'SELECT bus_no FROM buses WHERE bus_no=?',[$bus])->fetch()) throw new RuntimeException('Choose a bus from the list. Add it to the bus list first if needed.');
}
function require_role(string $role): void {
    if (empty($_SESSION['role'])) go('login.php');
    if ($_SESSION['role'] !== $role) { http_response_code(403); exit('You do not have permission to access this dashboard.'); }
    if (time()-($_SESSION['last_activity'] ?? 0)>1800) { $_SESSION=[]; go('login.php'); }
    if (time()-($_SESSION['last_activity'] ?? 0)>60) $_SESSION['last_activity']=time();

    if ($role==='staff') {
        if (empty($_SESSION['faculty_password_verified'])) { $_SESSION=[]; go('login.php'); }
        // Only verify against ERP when faculty_name is not yet cached in this session,
        // or every 5 minutes to periodically re-validate access.
        $needsERP = empty($_SESSION['faculty_name'])
            || (time() - ($_SESSION['erp_verified_at'] ?? 0)) > 300;
        if ($needsERP) {
            try { $row=query(db(true),"SELECT f_id,f_fname,f_lname FROM erp_faculty WHERE f_id=?",[$_SESSION['user_id']])->fetch(); }
            catch (Throwable $ex) {
                // If name is cached, allow navigation during transient ERP outage
                if (!empty($_SESSION['faculty_name'])) { return; }
                http_response_code(503); page_start('ERP verification unavailable'); echo '<div class="alert alert-warning">'.e(safe_error($ex)).'</div><a href="staff.php">Retry verification</a>'; page_end(); exit;
            }
            if (!$row || !faculty_enabled((string)$_SESSION['user_id'])) { $_SESSION=[]; go('login.php'); }
            $_SESSION['faculty_name']=trim($row['f_fname'].' '.$row['f_lname']);
            $_SESSION['erp_verified_at']=time();
        }
    }
}
function safe_error(Throwable $ex): string { return $ex instanceof RuntimeException && !$ex instanceof PDOException ? $ex->getMessage() : 'The operation could not be completed. Check database configuration and field lengths, then retry.'; }
function flash(string $text,string $type='success'): void { $_SESSION['flash']=[$text,$type]; }
function badge(?string $value): string { $value=$value ?: 'Not yet marked'; $cls=in_array($value,['Active','Present'],true)?'good':(in_array($value,['Inactive','Absent'],true)?'muted':'pending'); return '<span class="status '.$cls.'">'.e($value).'</span>'; }
// Theme-aware transparent lockups: violet in light mode, white in dark mode.
// Both images share the existing logo box; CSS shows only the active theme.
function college_logo(bool $system=false): string {
    $class=$system?'system-logo':'college-logo';
    $alt=e('Grace College of Engineering');
    return '<img class="'.$class.' logo-light" src="assets/grace-logo-light.png" alt="'.$alt.'" width="2172" height="724" decoding="async">'
        .'<img class="'.$class.' logo-dark" src="assets/grace-logo-dark.png" alt="'.$alt.'" width="2172" height="724" decoding="async">';
}
function asset_url(string $path): string { $mtime = @filemtime(__DIR__.'/'.$path); return $path.'?v='.($mtime !== false ? (string)$mtime : '1'); }
function page_start(string $title, ?string $role=null, string $active='', bool $cinematicIntro=false): void {
?> <!doctype html><html lang="en"<?=$cinematicIntro?' class="cinematic-intro"':''?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="description" content="Campus bus attendance and transport management"><title><?=e($title)?> · Grace College of Engineering</title><link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='12' fill='%23550861'/%3E%3Ctext x='12' y='44' font-size='40' fill='white'%3EB%3C/text%3E%3C/svg%3E"><script src="<?=e(asset_url('js/theme.js'))?>"></script><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet"><link href="<?=e(asset_url('css/style.css'))?>" rel="stylesheet"></head><body data-notification-csrf="<?=$role?e(csrf()):''?>" class="<?=$role?'app-shell':'auth-shell'?>"><canvas id="login-wave-canvas" class="login-wave-canvas" aria-hidden="true"></canvas><a class="skip-link" href="#main">Skip to content</a>
<header class="college-header"><a class="college-brand" href="<?=$role?e($role).'.php':'login.php'?>"><?=college_logo()?></a><div class="header-account"><?php if($role):?><span class="header-welcome">Welcome, <?=e($role==='staff'?($_SESSION['faculty_name']??'Faculty'):$_SESSION['username'])?></span><span class="caption-2"><?=e($role==='admin'?'Administrator':'Faculty / Staff')?></span><a class="header-notifications" href="<?=e($role)?>.php?action=notifications"><i class="bi bi-bell" aria-hidden="true"></i> Notifications</a><?php if(in_array($role,['admin','staff'],true)):?><form class="mobile-header-logout" method="post" action="login.php?action=logout"><?php csrf_field();?><button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Log out</button></form><?php endif;?><?php else:?><span class="header-welcome">Bus attendance</span><span class="caption-2">Campus transport management</span><?php endif;?></div></header>
<?php if($role): ?><aside class="sidebar" id="sidebar"><a class="brand" href="<?=$role?>.php"><span class="brand-icon"><i class="bi bi-bus-front" aria-hidden="true"></i></span><span class="brand-title">Bus Attendance<span>System</span></span></a><div class="nav-label">GRACE COLLEGE OF ENGINEERING</div><nav aria-label="Main navigation"><?php
    $items=$role==='admin'?['dashboard'=>['Dashboard','grid'],'students'=>['Student management','people'],'faculty'=>['Faculty management','person-gear'],'buses'=>['Bus management','bus-front'],'add_bus'=>['Add bus','plus-circle'],'sync_students'=>['Synchronize students','arrow-repeat'],'reports'=>['Attendance reports','bar-chart']]:['dashboard'=>['Dashboard','grid'],'attendance'=>['Bus attendance','check2-square'],'history'=>['Attendance history','clock-history']];
    $items['notifications']=['Notifications','bell'];
    foreach($items as $key=>$item) echo '<a '.($active===$key?'aria-current="page"':'').' class="nav-item '.($active===$key?'selected':'').'" href="'.$role.'.php?action='.$key.'"><i class="bi bi-'.$item[1].'" aria-hidden="true"></i>'.e($item[0]).'</a>';
?><form class="logout" method="post" action="login.php?action=logout"><?php csrf_field();?><button class="nav-item" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Log out</button></form></nav><div class="sidebar-footer developer-credits" aria-labelledby="developer-credits-title">
<h2 id="developer-credits-title">+ DEVELOPED BY</h2>
<p class="caption-2">R. Mohanprashad<br>M. Harishkumar<br>A. Sherwin</p>
<p class="caption-2">B.Tech AI&amp;DS (2023–2027 Batch)</p>
<p class="caption-2">Under the guidance of<br>Mrs. N. Nancy Chitra Thilaga<br>HOD of AI&amp;DS</p>
</div></aside><?php require __DIR__.'/mobile-navigation.php'; endif;?>
<div class="<?= $role?'workspace':'login-workspace' ?>"><?php if($role):?><header class="topbar navigation-only"><button class="menu-button" type="button" aria-controls="sidebar" aria-expanded="false" aria-label="Toggle navigation"><i class="bi bi-list"></i></button><a class="mobile-toolbar-notifications" href="<?=e($role)?>.php?action=notifications"><i class="bi bi-bell" aria-hidden="true"></i> Notifications</a></header><?php endif;?><main id="main"><div class="page-heading"><div><div class="eyebrow">GRACE COLLEGE OF ENGINEERING</div><h1 class="heading-4"><?=e($title)?></h1></div><div class="page-heading-side"><button type="button" class="theme-toggle-btn" id="theme-toggle" aria-label="Switch to dark mode" title="Switch to dark mode"><i class="bi bi-moon icon-moon" aria-hidden="true"></i><i class="bi bi-sun icon-sun" aria-hidden="true"></i></button><span class="header-date caption-2"><?=e(date('d-m-Y'))?></span></div></div><?php
    if(isset($_SESSION['attendance_confirmation'])){$message=$_SESSION['attendance_confirmation'];unset($_SESSION['attendance_confirmation']);echo '<aside class="attendance-confirmation" role="status" aria-live="polite"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><div><strong>Attendance saved</strong><p>'.e($message).'</p></div><button type="button" class="attendance-confirmation-close" aria-label="Dismiss confirmation"><i class="bi bi-x-lg" aria-hidden="true"></i></button></aside>';}
    if(isset($_SESSION['flash'])) { [$msg,$type]=$_SESSION['flash'];unset($_SESSION['flash']);echo '<div role="status" class="alert alert-'.e($type).'">'.e($msg).'</div>'; }
}
function page_end(bool $reportDownloads=false, bool $loginWave=false): void { echo '</main><footer class="page-footer caption-2">Grace College of Engineering · Bus attendance management</footer></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>';
    if ($reportDownloads) echo '<script src="js/vendor/jspdf.umd.min.js" defer></script><script src="js/vendor/jspdf.plugin.autotable.min.js" defer></script><script src="'.e(asset_url('js/report-pdf.js')).'" defer></script>';
    echo '<script src="'.e(asset_url('js/login-wave.js')).'" defer></script>';
    if ($loginWave) echo '<script src="'.e(asset_url('js/login-intro.js')).'" defer></script>';
    echo '<script src="'.e(asset_url('js/script.js')).'" defer></script></body></html>'; }
function stats(array $items, array $mobileLinks=[], ?string $activeLabel=null): void { echo '<section class="stats'.(count($items)===3?' stats-three':'').'" aria-label="Summary">';foreach($items as $label=>$value){echo '<article class="stat"><span class="caption-2">'.e($label).'</span><strong class="heading-3">'.e($value).'</strong>';if(isset($mobileLinks[$label]))echo '<a class="stat-mobile-link" href="'.e($mobileLinks[$label]).'" aria-label="'.e('View '.$label.' students').'"'.($activeLabel===$label?' aria-current="true"':'').'></a>';echo '</article>';}echo '</section>'; }
function pager(int $total,int $page,array $params): void { $pages=max(1,(int)ceil($total/25)); echo '<nav class="pagination-bar" aria-label="Pagination"><span class="caption-2">'.e($total).' records · Page '.$page.' of '.$pages.'</span><div>';foreach(['Previous'=>$page-1,'Next'=>$page+1] as $label=>$p) if($p>=1 && $p<=$pages) echo '<a class="btn btn-outline-secondary btn-sm" href="?'.e(http_build_query(array_merge($params,['page'=>$p]))).'">'.$label.'</a> ';echo '</div></nav>'; }

function sync_erp_students(PDO $local): int {
    $ERP=db(true);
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
    $existing=[];
    foreach(app_records($local,['students'])['students'] as $student)$existing[(string)$student['student_id']]=$student;
    $fields=['reg_no','student_name','year','dept'];
    $changed=array_values(array_filter($batch,function($student) use($existing,$fields){
        $old=$existing[$student['student_id']]??null;
        if(!$old)return true;
        foreach($fields as $field)if(($old[$field]??null)!==$student[$field])return true;
        return false;
    }));
    if(!$changed)return count($batch);
    $local->beginTransaction();
    try {
        store_put_batch($local,'students',$changed,['reg_no','student_name','year','dept']);
        $local->commit();
    } catch(Throwable $ex) { $local->rollBack();throw $ex; }
    return count($batch);

}
function student_directory_fingerprint(PDO $local): string {
    $rows=app_records($local,['students'])['students'];
    usort($rows,fn($a,$b)=>strcmp((string)$a['student_id'],(string)$b['student_id']));
    return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
}
