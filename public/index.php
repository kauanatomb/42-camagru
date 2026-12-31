<?php
require __DIR__ . '/../app/Core/Router.php';
require __DIR__ . '/../app/Core/Validator.php';
require __DIR__ .'/../app/Controllers/AuthController.php';
require __DIR__ .'/../app/Core/Session.php';
require __DIR__ .'/../app/Core/Csrf.php';
require __DIR__ .'/../app/Core/View.php';
require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/Core/Database.php';
require __DIR__ . '/../app/Models/User.php';
require __DIR__ . '/../app/Models/Image.php';
require __DIR__ . '/../app/Models/Like.php';
require __DIR__ . '/../app/Models/Comment.php';
require __DIR__ . '/../app/Core/Mailer.php';
require __DIR__ . '/../app/Controllers/GalleryController.php';
require __DIR__ . '/../app/Controllers/ProfileController.php';
require __DIR__ . '/../app/Controllers/EditingController.php';

Session::start();

$router = new Router();
$galleryController = new GalleryController();
$authController = new AuthController();
$profileController = new ProfileController();
$editingController = new EditingController();

$router->add('GET', '/', [$galleryController, 'index']);
$router->add('GET', '/image', [$galleryController, 'show']);
$router->add('POST', '/like', [$galleryController, 'storeLike']);
$router->add('POST', '/comment', [$galleryController, 'storeComment']);

$router->add('GET', '/signup', [$authController, 'showSignup']);
$router->add('POST', '/signup', [$authController, 'signup']);
$router->add('GET', '/confirm', [$authController, 'confirm']);

$router->add('POST', '/login', [new AuthController(), 'login']);
$router->add('GET', '/login', [new AuthController(), 'showLogin']);
$router->add('POST', '/logout', [$authController, 'logout']);

$router->add('GET', '/forgot', [$authController, 'showForgot']);
$router->add('POST', '/forgot', [$authController, 'forgot']);
$router->add('GET', '/reset', [$authController, 'showReset']);
$router->add('POST', '/reset', [$authController, 'reset']);

$router->add('GET', '/profile', [$profileController, 'show']);
$router->add('POST', '/profile', [$profileController, 'update']);

$router->add('GET', '/edit', [$editingController, 'show']);
$router->add('POST', '/edit', [$editingController, 'create']);
$router->add('POST', '/edit/delete', [$editingController, 'delete']);
$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);