<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Core\Request;
use App\Core\Router;
use App\Core\Container;
use App\Core\Database;
use App\Core\Responses\JsonResponse;
use App\Services\AuthServiceInterface;
use App\Services\ProductServiceInterface;
use App\Services\UserServiceInterface;
use App\Middleware\ApiAuthMiddleware;
use App\Middleware\ApiVerifiedMiddleware;
use App\Middleware\CorsMiddleware;

class ApiSecurityTest extends TestCase {
    private Router $router;
    private Container $container;
    private \PDO $db;
    private AuthServiceInterface $authService;
    private ProductServiceInterface $productService;

    public function setUp() {
        $_SESSION = [];
        $this->db = Database::getConnection();
        $this->container = new Container();

        $config = require __DIR__ . '/../../config/config.php';
        $servicesFactory = require __DIR__ . '/../../config/services.php';
        $services = $servicesFactory($config);

        $this->container->set(\PDO::class, fn() => $this->db);
        foreach ($services as $id => $factory) {
            if ($id !== \PDO::class) {
                $this->container->set($id, $factory);
            }
        }

        $this->container->set(\App\Core\Cache\CacheInterface::class, fn() => new \Tests\NullCache());
        $this->container->set(Container::class, fn() => $this->container);
        $this->container->set(Request::class, fn() => new Request([], [], [], [], [], []));
        $this->container->set(ApiAuthMiddleware::class, fn($c) => new ApiAuthMiddleware($c->get(AuthServiceInterface::class)));
        $this->container->set(ApiVerifiedMiddleware::class, fn($c) => new ApiVerifiedMiddleware($c->get(AuthServiceInterface::class)));
        $this->container->set(CorsMiddleware::class, fn() => new CorsMiddleware());

        $this->router = new Router($this->container);
        $routes = require __DIR__ . '/../../config/routes.php';
        foreach ($routes as $route) {
            $this->router->add($route['method'], $route['path'], $route['handler'], $route['middlewares'] ?? []);
        }

        $this->authService = $this->container->get(AuthServiceInterface::class);
        $this->productService = $this->container->get(ProductServiceInterface::class);

        unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['HTTP_X_CART_UUID'], $_SERVER['REQUEST_URI']);
    }

    public function tearDown() {
        $_SESSION = [];
        unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['HTTP_X_CART_UUID'], $_SERVER['REQUEST_URI']);
    }

    public function testUnverifiedUserBlockedFromApiCheckout() {
        $email = 'unverified_' . rand(1000, 9999) . '@example.com';
        $hash = password_hash('password', PASSWORD_DEFAULT);
        $this->db->prepare("INSERT INTO users (name, email, password_hash, role, is_verified) VALUES ('Unverified', ?, ?, 'customer', 0)")
            ->execute([$email, $hash]);

        $user = $this->container->get(UserServiceInterface::class)->findByEmail($email);
        $token = $this->authService->generateApiTokenForUser($user);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;

        $req = new Request([], [], ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/v1/checkout'], [], [], []);
        $res = $this->router->dispatch($req);

        $this->assertEquals(403, $res->getStatusCode());
        $body = json_decode($res->getContent(), true);
        $this->assertFalse($body['success']);
        $this->assertEquals('EMAIL_NOT_VERIFIED', $body['error']['code']);
    }

    public function testApiOrderLookupIsRateLimited() {
        $ip = '198.51.100.' . rand(10, 200);
        for ($i = 0; $i < 10; $i++) {
            $req = new Request([], ['order_reference' => '#999999', 'email' => 'nobody@example.com'], [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/api/v1/orders/lookup',
                'REMOTE_ADDR' => $ip
            ], [], [], []);
            $res = $this->router->dispatch($req);
            $this->assertEquals(404, $res->getStatusCode());
        }

        // 11th attempt should be rate limited
        $reqBlocked = new Request([], ['order_reference' => '#999999', 'email' => 'nobody@example.com'], [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/api/v1/orders/lookup',
            'REMOTE_ADDR' => $ip
        ], [], [], []);
        $resBlocked = $this->router->dispatch($reqBlocked);

        $this->assertEquals(429, $resBlocked->getStatusCode());
        $body = json_decode($resBlocked->getContent(), true);
        $this->assertEquals('RATE_LIMITED', $body['error']['code']);
    }

    public function testApiCartAddRejectsMismatchedVariantAndInvalidMetadata() {
        $slug1 = 'prod-one-' . rand(1000, 9999);
        $slug2 = 'prod-two-' . rand(1000, 9999);
        $this->db->prepare("INSERT INTO products (name, slug, price, stock, active, is_purchasable) VALUES ('Prod 1', ?, 10.00, 10, 1, 1)")->execute([$slug1]);
        $prod1Id = (int)$this->db->lastInsertId();
        $this->db->prepare("INSERT INTO products (name, slug, price, stock, active, is_purchasable) VALUES ('Prod 2', ?, 20.00, 10, 1, 1)")->execute([$slug2]);
        $prod2Id = (int)$this->db->lastInsertId();

        $this->db->prepare("INSERT INTO product_variants (product_id, name, sku, price, stock) VALUES (?, 'Var 2', ?, 20.00, 5)")
            ->execute([$prod2Id, 'SKU-V2-' . rand(1000, 9999)]);
        $var2Id = (int)$this->db->lastInsertId();

        $_SERVER['HTTP_X_CART_UUID'] = 'cart-sec-' . rand(1000, 9999);

        // Mismatched variant
        $reqVar = new Request([], ['product_id' => $prod1Id, 'variant_id' => $var2Id, 'quantity' => 1], [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/api/v1/cart/add'
        ], [], [], []);
        $resVar = $this->router->dispatch($reqVar);
        $this->assertEquals(400, $resVar->getStatusCode());
        $this->assertEquals('INVALID_VARIANT', json_decode($resVar->getContent(), true)['error']['code']);

        // Invalid non-array metadata
        $reqMeta = new Request([], ['product_id' => $prod1Id, 'quantity' => 1, 'metadata' => 'not-an-array'], [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/api/v1/cart/add'
        ], [], [], []);
        $resMeta = $this->router->dispatch($reqMeta);
        $this->assertEquals(400, $resMeta->getStatusCode());
        $this->assertEquals('INVALID_INPUT', json_decode($resMeta->getContent(), true)['error']['code']);

        $this->db->prepare("DELETE FROM products WHERE id IN (?, ?)")->execute([$prod1Id, $prod2Id]);
    }

    public function testApiRoutesDoNotAcceptSessionCookieFallback() {
        $email = 'sess_user_' . rand(1000, 9999) . '@example.com';
        $hash = password_hash('password', PASSWORD_DEFAULT);
        $this->db->prepare("INSERT INTO users (name, email, password_hash, role, is_verified) VALUES ('Sess User', ?, ?, 'customer', 1)")
            ->execute([$email, $hash]);
        $user = $this->container->get(UserServiceInterface::class)->findByEmail($email);

        $_SESSION['user'] = $user;
        $_SERVER['REQUEST_URI'] = '/api/v1/auth/me';

        $req = new Request([], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/v1/auth/me'], [], [], $_SESSION);
        $res = $this->router->dispatch($req);

        $this->assertEquals(401, $res->getStatusCode());
        $body = json_decode($res->getContent(), true);
        $this->assertEquals('UNAUTHORIZED', $body['error']['code']);
    }

    public function testCorsMiddlewareOmitsDisallowedOriginHeader() {
        $cors = new CorsMiddleware();
        $ref = new \ReflectionProperty(CorsMiddleware::class, 'allowedOrigins');
        $ref->setValue($cors, ['https://trusted.example.com']);

        $req = new Request([], [], ['HTTP_ORIGIN' => 'https://evil.example.com'], [], [], []);
        $res = new JsonResponse(['ok' => true]);
        $cors->addCorsHeaders($req, $res);

        $headers = $res->getHeaders();
        $this->assertFalse(isset($headers['Access-Control-Allow-Origin']));
        $this->assertFalse(isset($headers['Access-Control-Allow-Credentials']));
    }
}
