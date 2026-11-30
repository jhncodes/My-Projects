<?php
declare(strict_types=1);
require_once __DIR__.'/../config/database.php';

/** Audit-backed provenance applies only to the unchanged generated grade snapshot. */
final class GradeOrigin
{
    private $database;
    private ?array $labels=null;
    public function __construct(&$database=null) { $this->database=&$database; }
    public function annotate(array $row): array
    {
        if ($this->labels===null) {
            $this->labels=[];
            $sql='SELECT g.id,JSON_UNQUOTE(JSON_EXTRACT(a.details,"$.batch")) batch FROM grades g JOIN audit_logs a
                ON a.entity_id=CAST(g.id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci AND a.entity_type="grade" AND a.action="simulate_grade_demo"
                WHERE JSON_VALID(a.details) AND BINARY JSON_UNQUOTE(JSON_EXTRACT(a.details,"$.fingerprint"))=BINARY 
                SHA2(JSON_ARRAY(g.id,g.class_offering_id,g.student_id,g.prelim,g.midterm,g.final,g.overall,g.status,DATE_FORMAT(g.finalized_at,"%Y-%m-%d %H:%i:%s")),256)';
            foreach(mysqli_fetch_all(database_query(database_open($this->database),$sql),MYSQLI_ASSOC) as $label) { $this->labels[(int)$label['id']]=$label['batch']; }
        }
        $id=(int)($row['grade_id']??0);$batch=$this->labels[$id]??null;
        $row['is_simulated']=$batch!==null;$row['data_origin']=$batch!==null?'Simulated demo':($id?'Recorded grade':'Unrecorded');$row['simulation_batch']=$batch;
        return $row;
    }
}
