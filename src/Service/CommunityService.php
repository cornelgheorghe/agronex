<?php
namespace App\Service;
use App\Repository\EntryRepository;
class CommunityService {
 public const TOPICS=['Subvenții','Proiecte europene','Tehnologii agricole','Legislație','Piață și export','Cooperative'];
 public function __construct(private EntryRepository $repo) {}
 public function add(string $kind,string $owner,string $title,string $body): void { if(trim($title)===''||trim($body)===''||mb_strlen($title)>200||mb_strlen($body)>10000) throw new \InvalidArgumentException('Completează câmpurile corect.'); $this->repo->add($kind,$owner,trim($title),trim($body)); }
}
