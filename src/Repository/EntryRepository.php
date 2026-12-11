<?php
namespace App\Repository;
use Doctrine\DBAL\Connection;
class EntryRepository {
 public function __construct(private Connection $db) {}
 public function all(string $kind, ?string $owner=null): array { return $this->db->fetchAllAssociative('SELECT * FROM entries WHERE kind = ?'.($owner!==null?' AND owner = ?':'').' ORDER BY id DESC',$owner!==null?[$kind,$owner]:[$kind]); }
 public function add(string $kind,string $owner,string $title,string $body): void { $this->db->insert('entries',compact('kind','owner','title','body')); }
 public function view(int $id): void { $this->db->insert('views',['organization_id'=>$id]); }
 public function views(int $id): int { return (int)$this->db->fetchOne('SELECT COUNT(*) FROM views WHERE organization_id = ?',[$id]); }
}
