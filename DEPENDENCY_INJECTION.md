# Dependency Injection in Demoshop

## 1. Overview & Architectural Philosophy

Demoshop is built upon a **pure vanilla PHP 8.0+ stack** with a strict **Zero-Dependency Policy**. The codebase contains no external frameworks (such as Symfony, Laravel, or Laminas) and no Composer packages. 

To maintain clean separation of concerns, high testability, and decoupled modularity across the Model-View-Controller (MVC) architecture, the project utilizes a lightweight, custom-built Dependency Injection (DI) Container: [`App\Core\Container`](file:///Users/andy/dev/shop-demo/src/Core/Container.php#L9-L113).

### Key Architectural Tenets
* **Inversion of Control (IoC):** High-level modules (Controllers, Services) never instantiate their own low-level dependencies directly. Instead, dependencies are injected from the outside.
* **Interface-Driven Design:** Every business domain service and data repository defines an explicit interface under `src/Services/` or `src/Repositories/`. Consumer classes type-hint interfaces rather than concrete classes.
* **Constructor Property Promotion:** PHP 8's constructor property promotion is strictly mandated for all injected dependencies, eliminating boilerplate assignments.
* **Dual Resolution Engine:** The container supports both explicit factory definitions (for interfaces, configured services, and singletons) and automatic reflection-based autowiring (for concrete classes like Controllers and Middlewares).
* **Circular Dependency Detection:** The container dynamically tracks the active resolution path to detect circular reference cycles before they cause stack overflows.

---

## 2. The Container Engine (`App\Core\Container`)

The container implementation resides in [`src/Core/Container.php`](file:///Users/andy/dev/shop-demo/src/Core/Container.php#L9-L113). It acts as both an Inversion of Control container and an instance cache (shared singleton manager).

### Internal State & Properties

```php
namespace App\Core;

class Container {
    private array $services = [];               // Registered factory closures
    private array $instances = [];              // Instantiated singleton cache
    private array $resolving = [];              // Active resolution stack for cycle detection
    private static ?Container $instance = null; // Global static instance reference
}
```

* **`$services`:** Associative array mapping service identifiers (usually fully qualified interface or class names) to factory closures: `fn(Container $c) => instance`.
* **`$instances`:** Associative array caching instantiated objects. Once resolved, the instance is reused across all subsequent `get()` calls within the request or CLI execution lifecycle.
* **`$resolving`:** Stack map tracking service keys currently being resolved to prevent and detect circular dependency recursion.
* **`$instance`:** Holds the active container instance accessible via [`Container::getInstance()`](file:///Users/andy/dev/shop-demo/src/Core/Container.php#L19-L24).

---

## 3. Resolution Workflow

The entry point for retrieving services is [`Container::get(string $name)`](file:///Users/andy/dev/shop-demo/src/Core/Container.php#L33-L60).

```mermaid
flowchart TD
    Start["$container->get($name)"] --> CheckSelf{"Is $name Container itself?"}
    CheckSelf -- "Yes" --> ReturnSelf["Return $this (Container)"]
    CheckSelf -- "No" --> CheckCached{"Is $name in $instances?"}
    
    CheckCached -- "Yes" --> ReturnCached["Return cached instance"]
    CheckCached -- "No" --> CheckResolving{"Is $name in $resolving stack?"}
    
    CheckResolving -- "Yes" --> ThrowCycle["Throw Circular Dependency Exception"]
    CheckResolving -- "No" --> PushStack["Push $name to $resolving stack"]
    
    PushStack --> CheckFactory{"Is factory registered in $services?"}
    
    CheckFactory -- "Yes" --> RunFactory["Execute factory closure"]
    CheckFactory -- "No" --> RunResolve["Call resolve($name) via Reflection"]
    
    RunFactory --> CacheInstance["Cache in $instances[$name]"]
    RunResolve --> CacheInstance
    
    CacheInstance --> CleanupStack["Unset $resolving[$name] in finally block"]
    CleanupStack --> ReturnInstance["Return resolved instance"]
```

### 1. Self Resolution
If `Container::class` or `'App\Core\Container'` is requested, the container returns `$this`, allowing components such as the [`Router`](file:///Users/andy/dev/shop-demo/src/Core/Router.php#L7-L18) or [`QueueWorkCommand`](file:///Users/andy/dev/shop-demo/src/Commands/QueueWorkCommand.php#L13-L16) to have the container injected directly.

### 2. Singleton Instance Cache
The container checks `$this->instances[$name]`. If an instance already exists, it is returned immediately. This ensures database connections, loggers, caches, and stateful repositories maintain a single shared instance throughout the request.

### 3. Circular Dependency Detection
Before resolving any dependency, the container inspects `$this->resolving[$name]`:
```php
if (isset($this->resolving[$name])) {
    $path = array_keys($this->resolving);
    $path[] = $name;
    throw new Exception("Circular dependency detected: " . implode(" -> ", $path));
}

$this->resolving[$name] = true;
```
If class `A` requires `B`, and `B` requires `A`, the second call to `get(A)` triggers an immediate descriptive exception (e.g., `Circular dependency detected: App\Services\ClassA -> App\Services\ClassB -> App\Services\ClassA`). A `finally` block guarantees that `$resolving[$name]` is cleaned up upon return or error.

### 4. Factory Closures
If a custom resolver exists in `$this->services[$name]`, the container executes it, passing itself as the argument:
```php
$this->instances[$name] = $this->services[$name]($this);
return $this->instances[$name];
```

### 5. Reflection-Based Autowiring
If no factory is registered, the container invokes [`resolve($className)`](file:///Users/andy/dev/shop-demo/src/Core/Container.php#L65-L89):
1. **Instantiability check:** Verifies class existence and ensures it is instantiable (rejecting abstract classes, traits, and unmapped interfaces).
2. **Constructor analysis:** Inspects the constructor via `ReflectionClass::getConstructor()`. If no constructor exists, it instantiates `new $className()`.
3. **Parameter resolution:** For each constructor parameter in [`resolveDependencies()`](file:///Users/andy/dev/shop-demo/src/Core/Container.php#L94-L112):
   - If the parameter has a primitive/builtin type (e.g., `int`, `string`, `array`) or lacks a type-hint, the container uses the default value if defined: `$parameter->getDefaultValue()`.
   - If no default is available for a primitive parameter, it throws `Exception("Cannot resolve parameter {$parameter->getName()}")`.
   - If the parameter is type-hinted with a class or interface name, the container recursively calls `$this->get($type->getName())`.
4. **Instantiation & Caching:** The class is instantiated with resolved dependencies using `$reflectionClass->newInstanceArgs($dependencies)` and saved into `$this->instances[$className]`.

---

## 4. Modular Service Registration Architecture

Service definitions are registered through [`config/services.php`](file:///Users/andy/dev/shop-demo/config/services.php#L1-L37), which coordinates domain-specific registration files located in [`config/services/`](file:///Users/andy/dev/shop-demo/config/services/):

```
config/
├── config.php                      # Application configuration array ($config)
├── services.php                    # Master aggregator returning merged definitions
└── services/
    ├── core.php                    # Logger, Database (PDO), FileCache
    ├── repositories.php            # Repository interfaces -> Concrete PDO repositories
    ├── services.php                # Business domain service interfaces -> Implementations
    ├── events.php                  # EventDispatcherInterface and listener subscriptions
    └── commands.php                # CLI console command definitions
```

### Aggregation Mechanism
Each registration file returns a closure taking `($c, array $config)` and producing an associative array of mappings:
```php
// config/services.php
return function(array $config) {
    $services = [];
    $registrationFiles = [
        __DIR__ . '/services/core.php',
        __DIR__ . '/services/events.php',
        __DIR__ . '/services/repositories.php',
        __DIR__ . '/services/services.php',
        __DIR__ . '/services/commands.php',
    ];

    foreach ($registrationFiles as $file) {
        if (file_exists($file)) {
            $registrar = require $file;
            $mappings = $registrar(null, $config);
            $services = array_merge($services, $mappings);
        }
    }

    return $services;
};
```

### Registration Categories

#### 1. Core Services ([`config/services/core.php`](file:///Users/andy/dev/shop-demo/config/services/core.php#L1-L32))
Registers infrastructure primitives:
* `Psr\Log\LoggerInterface`: Instantiates [`App\Core\FileLogger`](file:///Users/andy/dev/shop-demo/src/Core/FileLogger.php) using path and debug settings from `$config`.
* `PDO::class`: Connects via [`App\Core\Database::getConnection()`](file:///Users/andy/dev/shop-demo/src/Core/Database.php#L16).
* `App\Core\Cache\CacheInterface`: Instantiates [`App\Core\Cache\FileCache`](file:///Users/andy/dev/shop-demo/src/Core/Cache/FileCache.php) with storage path fallback.

#### 2. Repositories ([`config/services/repositories.php`](file:///Users/andy/dev/shop-demo/config/services/repositories.php#L1-L119))
Binds every repository interface to its concrete class, injecting the shared `PDO` connection and logger:
```php
ProductRepositoryInterface::class => function($c) {
    return new ProductRepository($c->get(\PDO::class), $c->get(LoggerInterface::class));
},
OrderRepositoryInterface::class => function($c) {
    return new OrderRepository($c->get(\PDO::class), $c->get(LoggerInterface::class));
},
```

#### 3. Domain Services ([`config/services/services.php`](file:///Users/andy/dev/shop-demo/config/services/services.php#L1-L309))
Binds business domain interfaces to their concrete implementations, injecting repositories, auxiliary services, event dispatchers, and loggers:
```php
ProductServiceInterface::class => function($c) {
    return new ProductService(
        $c->get(ProductRepositoryInterface::class), 
        $c->get(AttributeServiceInterface::class), 
        $c->get(PromotionServiceInterface::class),
        $c->get(ProductVariantServiceInterface::class),
        $c->get(LoggerInterface::class),
        $c->get(CacheInterface::class),
        $c->get(EventDispatcherInterface::class),
        $c->get(CategoryServiceInterface::class)
    );
},
```

#### 4. Event Dispatcher & Listeners ([`config/services/events.php`](file:///Users/andy/dev/shop-demo/config/services/events.php#L1-L123))
Wires the central [`App\Core\Events\EventDispatcher`](file:///Users/andy/dev/shop-demo/src/Core/Events/EventDispatcher.php) and registers event listeners. Listeners are resolved lazily using closures:
```php
$dispatcher->addListener(
    OrderPlaced::class, 
    fn($e) => $c->get(OrderListener::class)->handle($e)
);
```

#### 5. CLI Console Commands ([`config/services/commands.php`](file:///Users/andy/dev/shop-demo/config/services/commands.php#L1-L69))
Configures commands that require specific constructor parameters or config flags:
```php
MigrateCommand::class => function($c) {
    return new MigrateCommand(
        $c->get(MigrationServiceInterface::class), 
        $c->get(CacheInterface::class),
        $c->get(LoggerInterface::class)
    );
},
```

---

## 5. Lifecycle Integration Points

The container is integrated at every entry point of the application:

### 1. HTTP Web Requests ([`public/index.php`](file:///Users/andy/dev/shop-demo/public/index.php#L144-L157))
1. **Container Instantiation:** A new `Container` instance is created at bootstrap.
2. **Request Registration:** The current HTTP request ([`App\Core\Request`](file:///Users/andy/dev/shop-demo/src/Core/Request.php)) is captured from globals and registered directly into the container:
   ```php
   $request = \App\Core\Request::createFromGlobals();
   $container->set(\App\Core\Request::class, fn() => $request);
   ```
3. **Service Registration:** Mappings from `config/services.php` are registered via `$container->set($id, $factory)`.
4. **Router Hand-off:** The container is passed to [`App\Core\Router`](file:///Users/andy/dev/shop-demo/src/Core/Router.php#L251).
5. **Controller & Middleware Resolution:**
   - Middlewares are instantiated via `$this->container->get($middleware)`.
   - Controllers are resolved via `$this->container->get($controllerClass)`. Any dependencies declared in the controller constructor are autowired automatically.

### 2. CLI Console Execution ([`cli/console.php`](file:///Users/andy/dev/shop-demo/cli/console.php#L27-L85))
1. Initializes `new Container()`.
2. Registers a synthetic `Request` object so CLI commands depending on request-aware services (such as `CurrencyService`) resolve cleanly.
3. Overrides `SettingsServiceInterface` with file-based configuration fallbacks.
4. Auto-discovers command classes in `src/Commands/` and resolves each command via `$container->get($className)`:
   ```php
   /** @var CommandInterface $command */
   $command = $container->get($className);
   $commands[$command->getName()] = $command;
   ```

### 3. Background Queue Worker ([`src/Commands/QueueWorkCommand.php`](file:///Users/andy/dev/shop-demo/src/Commands/QueueWorkCommand.php#L101-L105))
The queue worker has the container injected via constructor promotion. When picking up a serialized job, it resolves the listener class on the fly:
```php
$handler = $this->container->get($handlerClass);
$handler->handle($event);
```
This guarantees that listeners get fresh, properly wired dependencies and loggers.

### 4. Presentation Helpers & View Templates ([`src/Helpers.php`](file:///Users/andy/dev/shop-demo/src/Helpers.php#L27-L45))
View templates use global helper functions (e.g., `format_currency()`, `site_name()`, `csrf_token()`). These functions obtain required services via the static container bridge:
```php
function format_currency(float $amount, ?string $currency = null): string {
    $pricing = Container::getInstance()->get(\App\Services\PricingServiceInterface::class);
    return $pricing->format($amount, $currency);
}
```

---

## 6. Development Mandates & Best Practices

When adding or refactoring code in this project, adhere to the following mandates:

### 1. Always Type-Hint Interfaces, Never Implementations
Controllers and services must depend strictly on interfaces:

```php
// Good: Type-hint interface
public function __construct(
    protected ProductServiceInterface $productService,
    protected CartServiceInterface $cartService
) {}

// Forbidden: Concrete dependency coupling
public function __construct(
    protected ProductService $productService
) {}
```

### 2. Use PHP 8 Constructor Property Promotion
Declare visibility (`protected` or `private`) directly within the constructor arguments:

```php
namespace App\Services;

use App\Repositories\ProductRepositoryInterface;
use Psr\Log\LoggerInterface;

class ProductService implements ProductServiceInterface {
    public function __construct(
        protected ProductRepositoryInterface $productRepo,
        protected LoggerInterface $logger
    ) {}
}
```

### 3. No Direct Database Access in Controllers or Services
Never inject `PDO` into controllers or business services. All SQL execution is strictly reserved for classes implementing a repository interface under `src/Repositories/`.

### 4. Breaking Circular Dependencies
If two domain models interact bidirectionally:
1. **Prefer Event-Driven Decoupling:** Dispatch an event using `EventDispatcherInterface` instead of calling the second service directly.
2. **Lazy Resolution Bridge:** If synchronous execution within a transaction is strictly required, lazy-resolve the opposing service inside the method body via `Container::getInstance()->get(ServiceInterface::class)` (as demonstrated in [`OrderService::cancel()`](file:///Users/andy/dev/shop-demo/src/Services/OrderService.php#L206)).

---

## 7. Step-by-Step Guide: Adding a New Service

To introduce a new domain service into the project, follow these four steps:

### Step 1: Define the Interface
Create the contract in `src/Services/NotificationServiceInterface.php`:
```php
<?php
namespace App\Services;

interface NotificationServiceInterface {
    public function notifyUser(int $userId, string $message): bool;
}
```

### Step 2: Implement the Service Class
Create the concrete class in `src/Services/NotificationService.php`:
```php
<?php
namespace App\Services;

use App\Repositories\UserRepositoryInterface;
use Psr\Log\LoggerInterface;

class NotificationService implements NotificationServiceInterface {
    public function __construct(
        protected UserRepositoryInterface $userRepository,
        protected LoggerInterface $logger
    ) {}

    public function notifyUser(int $userId, string $message): bool {
        $user = $this->userRepository->findById($userId);
        if (!$user) {
            $this->logger->warning("User {id} not found for notification", ['id' => $userId]);
            return false;
        }
        $this->logger->info("Notified user {id}: {msg}", ['id' => $userId, 'msg' => $message]);
        return true;
    }
}
```

### Step 3: Register in Service Configuration
Add the binding to [`config/services/services.php`](file:///Users/andy/dev/shop-demo/config/services/services.php):
```php
use App\Services\NotificationServiceInterface;
use App\Services\NotificationService;
use App\Repositories\UserRepositoryInterface;
use Psr\Log\LoggerInterface;

// Inside the returned array:
NotificationServiceInterface::class => function($c) {
    return new NotificationService(
        $c->get(UserRepositoryInterface::class),
        $c->get(LoggerInterface::class)
    );
},
```

### Step 4: Inject and Consume
Inject the interface into any controller, middleware, or command:
```php
namespace App\Controllers;

use App\Services\NotificationServiceInterface;
use App\Core\Request;
use App\Core\Response;

class NotificationController {
    public function __construct(
        protected NotificationServiceInterface $notifications
    ) {}

    public function send(Request $request): Response {
        $this->notifications->notifyUser(1, "Hello from DI!");
        return json_response(['success' => true]);
    }
}
```
The router will automatically autowire `NotificationController`, resolve `NotificationServiceInterface`, instantiate `NotificationService`, and resolve its dependencies (`UserRepositoryInterface` and `LoggerInterface`).

---

## 8. Testing with the DI Container

Unit tests run via the custom runner [`tests/run.php`](file:///Users/andy/dev/shop-demo/tests/run.php). The container design makes unit and integration testing straightforward:

### Isolated Container per Test
Create an isolated container instance inside `setUp()` to avoid test cross-contamination:
```php
use Tests\TestCase;
use App\Core\Container;

class NotificationTest extends TestCase {
    private Container $container;

    public function setUp() {
        $this->container = new Container();
    }
}
```

### Mocking and Swapping Dependencies
Because the container stores factory closures, any service or repository can be swapped for a mock or fake implementation:
```php
public function testNotificationDispatchesProperly() {
    $mockRepo = new class implements UserRepositoryInterface {
        public function findById(int $id) {
            return (object)['id' => $id, 'email' => 'test@example.com'];
        }
        // ... stub remaining interface methods
    };

    // Override registration
    $this->container->set(UserRepositoryInterface::class, fn() => $mockRepo);

    $service = $this->container->get(NotificationServiceInterface::class);
    $this->assertTrue($service->notifyUser(1, "Test Message"));
}
```

### Tested Behaviors in [`tests/Unit/ContainerTest.php`](file:///Users/andy/dev/shop-demo/tests/Unit/ContainerTest.php)
The custom container's core behaviors are verified by unit tests covering:
* Service registration and factory retrieval (`testSetAndGet`).
* Singleton persistence across multiple `get()` calls (`testSingletonBehavior`).
* Reflection-based autowiring of classes without constructor arguments (`testAutowiringNoConstructor`).
* Recursive resolution of constructor dependencies (`testAutowiringWithDependencies`).
* Interface-to-concrete mapping resolution (`testInterfaceMapping`).
* Exception handling for non-existent classes (`testResolutionException`).
* Circular dependency cycle detection (`testCircularDependencyDetection`).
