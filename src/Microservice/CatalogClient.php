<?php
namespace App\Microservice;
use Symfony\Contracts\HttpClient\HttpClientInterface;
class CatalogClient {
 public function __construct(private HttpClientInterface $http, private string $url) {}
 public function get(string $resource): array { return $this->http->request('GET',$this->url.'/'.$resource,['timeout'=>5])->toArray(); }
}
