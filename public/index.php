<?php
require __DIR__ . '/../app/Core/Router.php';
require __DIR__ .'/../app/Controllers/AuthController.php';
require __DIR__ .'/../app/Core/Session.php';
require __DIR__ .'/../app/Core/Csrf.php';
require __DIR__ .'/../app/Core/View.php';

Session::start();

$router = new Router();

$router->add('GET', '/', function () {
    View::render('home', ['title' => 'Gallery']);
});

$router->add('POST', '/login', [new AuthController(), 'login']);

$router->add('GET', '/login', [new AuthController(), 'showLogin']);

$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);