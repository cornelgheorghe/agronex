<?php

namespace App\Microservice;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class CatalogClient
{
    public function __construct(
        private HttpClientInterface $http,
        private string $url,
        private string $username,
        private string $password
    ) {
    }

    public function get(string $resource): array
    {
        $options = [
            'timeout' => 5
        ];

        if ($this->username !== '' && $this->password !== '') {
            $options['auth_basic'] = [
                $this->username,
                $this->password
            ];
        }

        return $this->http
            ->request(
                'GET',
                $this->url . '/' . $resource,
                $options
            )
            ->toArray();
    }
}
