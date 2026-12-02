<?php

declare(strict_types=1);

use Hyperf\HttpServer\Contract\ResponseInterface;
use Hyperf\HttpServer\Router\Router;


/*Router::addRoute(['GET', 'POST', 'HEAD'], '/', function (ResponseInterface $response) {
    $htmlPath = BASE_PATH . '/index.html';
    if (file_exists($htmlPath)) {
        $htmlContent = file_get_contents($htmlPath);
        return $response->raw($htmlContent)->withHeader('Content-Type', 'text/html; charset=utf-8');
    }
    return $response->html('HTML file not found');
});*/


Router::get('/favicon.ico', function () {
    return '';
});

Router::addServer('ws', function () {
    Router::get('/ws/app', '\Ws\Controller\AppController');
});
Router::addServer('ws', function () {
    Router::get('/ws/admin', '\Ws\Controller\AdminController');
});