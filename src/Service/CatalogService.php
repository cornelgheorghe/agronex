<?php
namespace App\Service;
use App\Microservice\CatalogClient;
class CatalogService {
 public function __construct(private CatalogClient $client) {}
 public function list(string $kind,string $q='',string $region=''): array { return array_values(array_filter($this->client->get($kind),fn($x)=>($q===''||mb_stripos($x['name'].' '.$x['description'],$q)!==false)&&($region===''||($x['region']??'')===$region))); }
 public function find(string $kind,int $id): ?array { foreach($this->list($kind) as $item) if($item['id']===$id)return $item; return null; }
}
