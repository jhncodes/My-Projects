<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';

/** Activity assignments are separate from academic section/enrollment and attendance evidence. */
final class RecollectionRoster
{
    private $database;
    public function __construct(&$database = null) { $this->database =& $database; }
    private function rows(string $sql,array $args=[]): array { return mysqli_fetch_all(database_query(database_open($this->database),$sql,$args),MYSQLI_ASSOC); }
    private function scalar(string $sql,array $args=[]): mixed { return mysqli_fetch_column(database_query(database_open($this->database),$sql,$args)); }
    private function manager(?int $actor=null): array
    {
        $user=auth_user($this->database);
        if(!$user || !auth_can($this->database,'manage_recollections') || ($actor!==null && (int)$user['id']!==$actor)) throw new DomainException('You do not have permission to manage this activity roster.');
        return $user;
    }
    public function canManageStudents(): bool
    {
        $user=auth_user($this->database);
        return $user && auth_can($this->database,'manage_recollections') && array_intersect(array_map('strtolower',$user['role_names']??[]),['administrator','celam'])!==[];
    }
    private function writer(int $actor,string $reason): string
    {
        $this->manager($actor);
        if(!$this->canManageStudents()) throw new DomainException('Only Administrator and CELAM roles can change student activity assignments.');
        $reason=trim($reason);
        if(mb_strlen($reason)<3 || mb_strlen($reason)>255) throw new DomainException('Enter a reason between 3 and 255 characters.');
        return $reason;
    }
    private function alias(string $alias): string
    {
        if(!preg_match('/\A[a-z_][a-z0-9_]*\z/i',$alias))throw new LogicException('Invalid activity query alias.');return $alias;
    }
    public function activeCondition(string $alias): string
    {
        $alias=$this->alias($alias);
        return 'NOT EXISTS(SELECT 1 FROM recollection_roster_adjustments rro WHERE rro.recollection_id='.$alias.'.recollection_id AND rro.user_id='.$alias.'.user_id AND rro.excluded=1)';
    }
    /** Preserve the existing absence ledger until CELAM/Admin records an explicit clearance. */
    public function deficiencyCondition(string $attendance='ra',string $activity='r'): string
    {
        $attendance=$this->alias($attendance);$this->alias($activity);
        return $attendance.'.status="Absent" AND NOT EXISTS(SELECT 1 FROM recollection_roster_adjustments resolved WHERE resolved.recollection_id='.$attendance.'.recollection_id AND resolved.user_id='.$attendance.'.user_id AND resolved.deficiency_cleared=1)';
    }
    public function activity(int $id): array
    {
        $this->manager();
        $row=$this->rows('SELECT r.*,s.name section_name FROM recollections r JOIN sections s ON s.id=r.section_id WHERE r.id=?',[$id])[0]??null;
        if(!$row)throw new DomainException('This recollection or retreat could not be found.');
        return $row;
    }
    public function listing(int $id,array $input=[]): array
    {
        $activity=$this->activity($id);$q=mb_substr(trim(is_scalar($input['q']??'')?(string)($input['q']??''):''),0,100);
        $view=(string)($input['view']??'active');$status=(string)($input['status']??'all');$sort=(string)($input['sort']??'name');
        if(!in_array($view,['active','history'],true)||!in_array($status,['all','Attended','Late','Absent','Excused','unrecorded'],true))throw new DomainException('Choose valid roster filters.');
        $sorts=['name'=>'u.last_name,u.first_name,u.id','status'=>'COALESCE(a.status,"Not recorded"),u.last_name,u.first_name,u.id','school_id'=>'u.school_id,u.id'];
        if(!isset($sorts[$sort]))throw new DomainException('Choose a valid student sort.');
        $base=' FROM recollection_participants p JOIN users u ON u.id=p.user_id LEFT JOIN sections s ON s.id=u.section_id
            LEFT JOIN recollection_attendance a ON a.recollection_id=p.recollection_id AND a.user_id=p.user_id
            LEFT JOIN recollection_roster_adjustments o ON o.recollection_id=p.recollection_id AND o.user_id=p.user_id
            LEFT JOIN recollections replacement ON replacement.id=o.replacement_recollection_id
            LEFT JOIN recollection_attendance ma ON ma.recollection_id=o.replacement_recollection_id AND ma.user_id=p.user_id WHERE p.recollection_id=?';
        $summary=$this->rows('SELECT COUNT(CASE WHEN COALESCE(o.excluded,0)=0 THEN 1 END) participants,
            COUNT(CASE WHEN COALESCE(o.excluded,0)=0 AND a.status IN("Attended","Late") THEN 1 END) attended,
            COUNT(CASE WHEN COALESCE(o.excluded,0)=0 AND a.status="Absent" THEN 1 END) absent,
            COUNT(CASE WHEN COALESCE(o.excluded,0)=0 AND a.status="Excused" THEN 1 END) excused,
            COUNT(CASE WHEN COALESCE(o.excluded,0)=0 AND a.id IS NULL THEN 1 END) unrecorded,
            COUNT(CASE WHEN o.excluded=1 THEN 1 END) removed,
            COUNT(CASE WHEN a.status="Absent" AND COALESCE(o.deficiency_cleared,0)=0 AND EXISTS(SELECT 1 FROM roles sr WHERE LOWER(sr.name)="student" AND (sr.id=u.role_id OR EXISTS(SELECT 1 FROM user_roles sur WHERE sur.user_id=u.id AND sur.role_id=sr.id))) THEN 1 END) deficiencies'.$base,[$id])[0];
        $where=$view==='active'?' AND COALESCE(o.excluded,0)=0':' AND o.excluded=1';$args=[$id];
        if($q!==''){$where.=' AND (u.school_id LIKE ? OR CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) LIKE ?)';$find='%'.addcslashes($q,'%_\\').'%';$args[]=$find;$args[]=$find;}
        if($status==='unrecorded')$where.=' AND a.id IS NULL';elseif($status!=='all'){$where.=' AND a.status=?';$args[]=$status;}
        $total=(int)$this->scalar('SELECT COUNT(*)'.$base.$where,$args);$pages=max(1,(int)ceil($total/25));$page=min($pages,max(1,(int)($input['roster_page']??1)));$offset=($page-1)*25;
        $rows=$this->rows('SELECT u.id user_id,u.school_id,u.status account_status,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) student,s.name home_section,
            COALESCE(a.status,"Not recorded") attendance_status,a.time_in,a.time_out,a.source,a.notes,COALESCE(o.excluded,0) excluded,
            o.reason assignment_reason,o.replacement_recollection_id,replacement.title replacement_title,replacement.status replacement_status,
            ma.status replacement_attendance,COALESCE(o.deficiency_cleared,0) deficiency_cleared,o.clear_reason,o.cleared_at,
            EXISTS(SELECT 1 FROM roles role WHERE LOWER(role.name)="student" AND (role.id=u.role_id OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id AND ur.role_id=role.id))) is_student,
            (SELECT GROUP_CONCAT(DISTINCT role.name ORDER BY role.name SEPARATOR ", ") FROM roles role WHERE role.id=u.role_id OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id AND ur.role_id=role.id)) roles'
            .$base.$where.' ORDER BY '.$sorts[$sort].' LIMIT 25 OFFSET '.$offset,$args);
        foreach($rows as &$row){$row['user_id']=(int)$row['user_id'];$row['excluded']=(bool)$row['excluded'];$row['is_student']=(bool)$row['is_student'];$row['replacement_completed']=in_array($row['replacement_attendance'],['Attended','Late'],true)&&in_array($row['replacement_status'],['open','closed'],true);$row['deficiency_cleared']=(bool)$row['deficiency_cleared'];$row['deficiency_pending']=$row['is_student']&&$row['attendance_status']==='Absent'&&!$row['deficiency_cleared'];}
        unset($row);foreach($summary as &$n)$n=(int)$n;unset($n);
        return ['ok'=>true,'activity'=>$activity,'summary'=>$summary,'rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages,'filters'=>['q'=>$q,'view'=>$view,'status'=>$status,'sort'=>$sort],'can_manage_students'=>$this->canManageStudents()];
    }
    public function replacements(int $id,int $userId): array
    {
        $source=$this->activity($id);
        return $this->rows('SELECT r.id,r.title,r.type,r.date,r.end_date,r.status,s.name section_name FROM recollections r JOIN sections s ON s.id=r.section_id
            WHERE r.id<>? AND r.type=? AND r.status IN("draft","scheduled","open")
            AND NOT EXISTS(SELECT 1 FROM recollection_participants p WHERE p.recollection_id=r.id AND p.user_id=? AND '.$this->activeCondition('p').') ORDER BY r.date,r.start_time,r.id',[$id,$source['type'],$userId]);
    }
    private function student(int $id,bool $active=true): array
    {
        $row=$this->rows('SELECT u.id,u.status FROM users u WHERE u.id=? AND EXISTS(SELECT 1 FROM roles role WHERE LOWER(role.name)="student" AND (role.id=u.role_id OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id AND ur.role_id=role.id)))',[$id])[0]??null;
        if(!$row || ($active && $row['status']!=='active'))throw new DomainException('Choose an active student account.');return $row;
    }
    private function adjustment(int $id,int $user,int $excluded,?int $replacement,int $actor,string $reason): void
    {
        database_query(database_open($this->database),'INSERT INTO recollection_roster_adjustments(recollection_id,user_id,excluded,replacement_recollection_id,reason,changed_by) VALUES(?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE excluded=VALUES(excluded),replacement_recollection_id=VALUES(replacement_recollection_id),reason=VALUES(reason),changed_by=VALUES(changed_by),changed_at=CURRENT_TIMESTAMP',[$id,$user,$excluded,$replacement,$reason,$actor]);
    }
    public function invalidateReports(): void
    {
        if ($this->scalar("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='analytics_cache'")) mysqli_query(database_open($this->database),'DELETE FROM analytics_cache');
    }
    private function assign(int $id,int $user,int $actor,string $reason): void
    {
        database_query(database_open($this->database),'INSERT IGNORE INTO recollection_target_users(recollection_id,user_id) VALUES(?,?)',[$id,$user]);
        database_query(database_open($this->database),'INSERT IGNORE INTO recollection_participants(recollection_id,user_id) VALUES(?,?)',[$id,$user]);
        $this->adjustment($id,$user,0,null,$actor,$reason);
    }
    public function add(int $id,int $user,int $actor,string $reason,string $initialStatus=''): void
    {
        $reason=$this->writer($actor,$reason);$this->student($user);$pdo=database_open($this->database);if(transaction_active($pdo))throw new LogicException('Roster changes must own their transaction.');transaction_begin($pdo);
        try{
            $activity=$this->rows('SELECT * FROM recollections WHERE id=? FOR UPDATE',[$id])[0]??null;
            if(!$activity||$activity['status']==='cancelled')throw new DomainException('This activity is unavailable for new assignments.');
            if($this->scalar('SELECT 1 FROM recollection_participants p WHERE p.recollection_id=? AND p.user_id=? AND '.$this->activeCondition('p'),[$id,$user]))throw new DomainException('This student is already on the activity roster.');
            if($this->scalar('SELECT 1 FROM recollection_roster_adjustments WHERE recollection_id=? AND user_id=? AND replacement_recollection_id IS NOT NULL',[$id,$user]))throw new DomainException('This student already has a replacement activity. Manage their current replacement instead.');
            if($activity['status']==='closed'&&!in_array($initialStatus,['Attended','Late','Absent','Excused'],true))throw new DomainException('Choose the attendance outcome explicitly when adding a student to a closed activity.');
            if($activity['status']!=='closed'&&$initialStatus!=='')throw new DomainException('Add the student first, then record attendance separately.');
            $this->assign($id,$user,$actor,$reason);
            if($activity['status']==='closed')database_query($pdo,'INSERT INTO recollection_attendance(recollection_id,user_id,status,source,recorded_by,notes,time_in) VALUES(?,?,?,"manual",?,?,?)
                ON DUPLICATE KEY UPDATE status=VALUES(status),source="manual",recorded_by=VALUES(recorded_by),notes=VALUES(notes),time_in=COALESCE(time_in,VALUES(time_in))',[$id,$user,$initialStatus,$actor,$reason,in_array($initialStatus,['Attended','Late'],true)?date('Y-m-d H:i:s'):null]);
            (new Audit($this->database))->log($actor,'add_recollection_student','recollection',$id,'Student '.$user.': '.$reason);$this->invalidateReports();transaction_commit($pdo);
        }catch(Throwable $e){if(transaction_active($pdo))transaction_rollback($pdo);throw $e;}
    }
    public function remove(int $id,int $user,int $actor,string $reason): void
    {
        $reason=$this->writer($actor,$reason);$this->student($user,false);$pdo=database_open($this->database);if(transaction_active($pdo))throw new LogicException('Roster changes must own their transaction.');transaction_begin($pdo);
        try{
            $activity=$this->rows('SELECT * FROM recollections WHERE id=? FOR UPDATE',[$id])[0]??null;
            if(!$activity||$activity['status']==='cancelled')throw new DomainException('This activity cannot be changed.');
            if(!$this->scalar('SELECT 1 FROM recollection_participants p WHERE p.recollection_id=? AND p.user_id=? AND '.$this->activeCondition('p'),[$id,$user]))throw new DomainException('This student is not on the active roster.');
            $this->adjustment($id,$user,1,null,$actor,$reason);database_query($pdo,'DELETE FROM recollection_target_users WHERE recollection_id=? AND user_id=?',[$id,$user]);
            (new Audit($this->database))->log($actor,'remove_recollection_student','recollection',$id,'Student '.$user.': '.$reason);$this->invalidateReports();transaction_commit($pdo);
        }catch(Throwable $e){if(transaction_active($pdo))transaction_rollback($pdo);throw $e;}
    }
    public function move(int $source,int $target,int $user,int $actor,string $reason): void
    {
        $reason=$this->writer($actor,$reason);$this->student($user);
        if($source===$target)throw new DomainException('Choose a different replacement activity.');
        $pdo=database_open($this->database);if(transaction_active($pdo))throw new LogicException('Roster changes must own their transaction.');transaction_begin($pdo);
        try{
            $ids=[$source,$target];sort($ids);
            $locked=$this->rows('SELECT * FROM recollections WHERE id IN(?,?) ORDER BY id FOR UPDATE',$ids);$activities=array_column($locked,null,'id');
            if(!isset($activities[$source],$activities[$target])||$activities[$source]['status']==='cancelled'||!in_array($activities[$target]['status'],['draft','scheduled','open'],true))throw new DomainException('Choose an available scheduled or open replacement activity.');
            if($activities[$source]['type']!==$activities[$target]['type'])throw new DomainException('A replacement must be the same activity type.');
            if(!$this->scalar('SELECT 1 FROM recollection_participants p WHERE p.recollection_id=? AND p.user_id=? AND '.$this->activeCondition('p'),[$source,$user]))throw new DomainException('This student is no longer on the source roster.');
            $status=$this->scalar('SELECT status FROM recollection_attendance WHERE recollection_id=? AND user_id=?',[$source,$user]);
            if($status&&!in_array($status,['Absent'],true))throw new DomainException('A student with recorded attendance or an excuse cannot be moved as a no-show.');
            if($this->scalar('SELECT 1 FROM recollection_participants p WHERE p.recollection_id=? AND p.user_id=? AND '.$this->activeCondition('p'),[$target,$user]))throw new DomainException('The student is already assigned to that activity.');
            $this->assign($target,$user,$actor,$reason);
            $this->adjustment($source,$user,1,$target,$actor,$reason);
            database_query($pdo,'DELETE FROM recollection_target_users WHERE recollection_id=? AND user_id=?',[$source,$user]);
            (new Audit($this->database))->log($actor,'move_recollection_student','recollection',$source,'Student '.$user.' moved to activity '.$target.': '.$reason);$this->invalidateReports();transaction_commit($pdo);
        }catch(Throwable $e){if(transaction_active($pdo))transaction_rollback($pdo);throw $e;}
    }
    public function clearDeficiency(int $id,int $user,int $actor,string $reason,bool $clear=true): void
    {
        $reason=$this->writer($actor,$reason);$this->student($user,false);$pdo=database_open($this->database);if(transaction_active($pdo))throw new LogicException('Roster changes must own their transaction.');transaction_begin($pdo);
        try {
            if(!$this->scalar('SELECT id FROM recollections WHERE id=? FOR UPDATE',[$id]))throw new DomainException('The activity could not be found.');
            if(!$this->scalar('SELECT id FROM recollection_attendance WHERE recollection_id=? AND user_id=? AND status="Absent" FOR UPDATE',[$id,$user]))throw new DomainException('This student has no recorded absence to resolve.');
            $previous=(bool)$this->scalar('SELECT deficiency_cleared FROM recollection_roster_adjustments WHERE recollection_id=? AND user_id=?',[$id,$user]);
            if($previous===$clear)throw new DomainException($clear?'The deficiency has already been cleared.':'The deficiency is already outstanding.');
            database_query($pdo,'INSERT INTO recollection_roster_adjustments(recollection_id,user_id,excluded,reason,changed_by,deficiency_cleared,cleared_by,cleared_at,clear_reason)
                VALUES(?,?,0,?,?,?, ?,?,?) ON DUPLICATE KEY UPDATE deficiency_cleared=VALUES(deficiency_cleared),cleared_by=VALUES(cleared_by),cleared_at=VALUES(cleared_at),clear_reason=VALUES(clear_reason)',
                [$id,$user,$reason,$actor,$clear?1:0,$clear?$actor:null,$clear?date('Y-m-d H:i:s'):null,$clear?$reason:null]);
            (new Audit($this->database))->log($actor,$clear?'clear_recollection_deficiency':'reinstate_recollection_deficiency','recollection',$id,'Student '.$user.': '.$reason);
            $this->invalidateReports();transaction_commit($pdo);
        } catch(Throwable $error){if(transaction_active($pdo))transaction_rollback($pdo);throw $error;}
    }

}
