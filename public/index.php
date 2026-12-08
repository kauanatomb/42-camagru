<?php
require __DIR__ . '/../app/Core/Router.php';
require __DIR__ .'/../app/Controllers/AuthController.php';

$router = new Router();

$router->add('GET', '/', function () {
    echo 'Home page';
});

$router->add('POST', '/login', function () {
    echo 'Process login';
});

$router->add('GET', '/login', [new AuthController(), 'showLogin']);

$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);