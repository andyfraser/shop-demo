# Events & Scheduled Tasks in Demoshop

## 1. Overview & Architecture

Demoshop incorporates two decoupled, zero-dependency background execution subsystems:
1. **The Event Dispatcher & Asynchronous Queue Subsystem:** A publish-subscribe event system supporting synchronous listeners and background asynchronous job queuing with automatic retry backoff.
2. **The Task Scheduler Subsystem:** A cron-like command scheduler executing periodic maintenance tasks at predefined intervals with concurrency locking, execution tracking, and an administrative control panel.

Both systems are built strictly with PHP 8.0+ standard library features, utilizing file-based non-blocking locks (`flock`) and the application database (`PDO`) without external queuing services (such as Redis or RabbitMQ) or third-party cron daemons.

---

## 2. The Event Subsystem

The event subsystem allows domain logic (such as order placement, inventory updates, or user registration) to notify other components without tight coupling.

### Core Contracts & Classes

| Component | Path | Description |
|---|---|---|
| [`Event`](file:///Users/andy/dev/shop-demo/src/Core/Events/Event.php#L5-L19) | `src/Core/Events/Event.php` | Base abstract event providing event name identification and propagation controls (`stopPropagation()`). |
| [`EventDispatcherInterface`](file:///Users/andy/dev/shop-demo/src/Core/Events/EventDispatcherInterface.php#L5-L9) | `src/Core/Events/EventDispatcherInterface.php` | Dispatches events and attaches listeners. |
| [`EventDispatcher`](file:///Users/andy/dev/shop-demo/src/Core/Events/EventDispatcher.php#L8-L90) | `src/Core/Events/EventDispatcher.php` | Coordinates synchronous execution, priority sorting, and async offloading to the queue. |
| [`ListenerInterface`](file:///Users/andy/dev/shop-demo/src/Core/Events/ListenerInterface.php#L5-L7) | `src/Core/Events/ListenerInterface.php` | Contract for listener classes exposing `handle(Event $event): void`. |
| [`ShouldQueue`](file:///Users/andy/dev/shop-demo/src/Core/Events/ShouldQueue.php#L8-L23) | `src/Core/Events/ShouldQueue.php` | Marker interface indicating a listener must be executed asynchronously via the background queue. |

---

### Event Dispatching Workflow

When an event is dispatched through [`EventDispatcher::dispatch(Event $event)`](file:///Users/andy/dev/shop-demo/src/Core/Events/EventDispatcher.php#L16-L57):
1. **Priority Sorting:** Listeners registered for the event are sorted in descending order of priority using `krsort()`.
2. **Propagation Check:** If any listener calls `$event->stopPropagation()`, execution stops immediately.
3. **Queue Detection:** The dispatcher checks whether the listener implements [`ShouldQueue`](file:///Users/andy/dev/shop-demo/src/Core/Events/ShouldQueue.php#L8-L23) or is a class name of an asynchronous listener.
   - **If Asynchronous:** The listener and serialized event are pushed to the background database queue via [`QueueServiceInterface`](file:///Users/andy/dev/shop-demo/src/Services/QueueServiceInterface.php).
   - **If Synchronous:** The listener executes immediately in-process.

```mermaid
flowchart TD
    Start["$dispatcher->dispatch($event)"] --> HasListeners{"Any listeners registered?"}
    HasListeners -- "No" --> ReturnEvent["Return $event"]
    HasListeners -- "Yes" --> SortPriority["Sort listeners by priority descending"]
    
    SortPriority --> LoopListeners["Iterate next listener"]
    LoopListeners --> CheckPropagation{"Is propagation stopped?"}
    
    CheckPropagation -- "Yes" --> ReturnEvent
    CheckPropagation -- "No" --> CheckShouldQueue{"Does listener implement ShouldQueue?"}
    
    CheckShouldQueue -- "Yes" --> PushQueue["Serialize event and insert into jobs table"]
    CheckShouldQueue -- "No" --> RunSync["Execute listener: $listener->handle($event)"]
    
    PushQueue --> NextListener{"More listeners?"}
    RunSync --> NextListener
    
    NextListener -- "Yes" --> LoopListeners
    NextListener -- "No" --> ReturnEvent
```

---

### Registered Domain Events & Listeners

All application events and listener bindings are defined in [`config/services/events.php`](file:///Users/andy/dev/shop-demo/config/services/events.php#L1-L123):

| Event | Fired By | Registered Listeners | Mode |
|---|---|---|---|
| [`OrderPlaced`](file:///Users/andy/dev/shop-demo/src/Events/OrderPlaced.php) | `OrderService::createOrder` | [`OrderListener`](file:///Users/andy/dev/shop-demo/src/Listeners/OrderListener.php) (Email & Notifications)<br>[`InventoryListener`](file:///Users/andy/dev/shop-demo/src/Listeners/InventoryListener.php) (Deducts stock)<br>[`ProductAvailabilityListener`](file:///Users/andy/dev/shop-demo/src/Listeners/ProductAvailabilityListener.php) (Syncs purchasable flags)<br>[`AsyncDemoListener`](file:///Users/andy/dev/shop-demo/src/Listeners/AsyncDemoListener.php) | Sync<br>Sync<br>Sync<br>**Async (Queue)** |
| [`OrderStatusUpdated`](file:///Users/andy/dev/shop-demo/src/Events/OrderStatusUpdated.php) | `OrderService::updateStatus` | [`OrderListener`](file:///Users/andy/dev/shop-demo/src/Listeners/OrderListener.php)<br>[`VirtualProductListener`](file:///Users/andy/dev/shop-demo/src/Listeners/VirtualProductListener.php) (Fulfills digital licenses) | Sync<br>Sync |
| [`RefundProcessed`](file:///Users/andy/dev/shop-demo/src/Events/RefundProcessed.php) | `ReturnService::processRefund` | [`OrderListener`](file:///Users/andy/dev/shop-demo/src/Listeners/OrderListener.php) | Sync |
| [`UserLoggedIn`](file:///Users/andy/dev/shop-demo/src/Events/UserLoggedIn.php) | `AuthService::login` | [`AuthListener`](file:///Users/andy/dev/shop-demo/src/Listeners/AuthListener.php) (Resets failed attempts) | Sync |
| [`UserLoginFailed`](file:///Users/andy/dev/shop-demo/src/Events/UserLoginFailed.php) | `AuthService::login` | [`AuthListener`](file:///Users/andy/dev/shop-demo/src/Listeners/AuthListener.php) (Increments rate limits) | Sync |
| [`UserRegistered`](file:///Users/andy/dev/shop-demo/src/Events/UserRegistered.php) | `UserService::register` | [`UserListener`](file:///Users/andy/dev/shop-demo/src/Listeners/UserListener.php) (Sends welcome & verification email) | Sync |
| [`EmailVerified`](file:///Users/andy/dev/shop-demo/src/Events/EmailVerified.php) | `AuthService::verifyEmail` | [`UserListener`](file:///Users/andy/dev/shop-demo/src/Listeners/UserListener.php) | Sync |
| [`StockUpdated`](file:///Users/andy/dev/shop-demo/src/Events/StockUpdated.php) | `ProductService::updateStock` | [`InventoryListener`](file:///Users/andy/dev/shop-demo/src/Listeners/InventoryListener.php)<br>[`ProductAvailabilityListener`](file:///Users/andy/dev/shop-demo/src/Listeners/ProductAvailabilityListener.php) | Sync<br>Sync |
| [`ReviewSubmitted`](file:///Users/andy/dev/shop-demo/src/Events/ReviewSubmitted.php) | `ReviewService::submit` | [`ReviewListener`](file:///Users/andy/dev/shop-demo/src/Listeners/ReviewListener.php) | Sync |
| [`ReviewApproved`](file:///Users/andy/dev/shop-demo/src/Events/ReviewApproved.php) | `ReviewService::approve` | [`ReviewListener`](file:///Users/andy/dev/shop-demo/src/Listeners/ReviewListener.php) (Recalculates product rating) | Sync |
| [`SettingUpdated`](file:///Users/andy/dev/shop-demo/src/Events/SettingUpdated.php) | `SettingsService::set` | [`AuditListener`](file:///Users/andy/dev/shop-demo/src/Listeners/AuditListener.php) (Records audit log entry) | Sync |
| [`AbandonCartDetected`](file:///Users/andy/dev/shop-demo/src/Events/AbandonCartDetected.php) | `RecoverCartsCommand` | [`RecoverCartListener`](file:///Users/andy/dev/shop-demo/src/Listeners/RecoverCartListener.php) (Sends recovery email) | **Async (Queue)** |

---

## 3. The Asynchronous Background Queue

When tasks require long-running execution (e.g. sending transactional emails, remote API sync, heavy data processing), they are deferred to the database queue.

### Database Schema (`jobs` table)

Managed via migrations [`m0028_create_jobs_table.php`](file:///Users/andy/dev/shop-demo/migrations/m0028_create_jobs_table.php) and [`m0029_add_available_at_to_jobs.php`](file:///Users/andy/dev/shop-demo/migrations/m0029_add_available_at_to_jobs.php):

* `id`: Auto-incrementing primary key.
* `handler_class`: Fully qualified name of the listener class implementing [`ListenerInterface`](file:///Users/andy/dev/shop-demo/src/Core/Events/ListenerInterface.php).
* `payload`: PHP-serialized representation of the [`Event`](file:///Users/andy/dev/shop-demo/src/Core/Events/Event.php) object.
* `status`: Job state: `'pending'`, `'processing'`, `'completed'`, or `'failed'`.
* `attempts`: Number of times the job has been attempted.
* `error`: Stack trace and error message if execution fails.
* `available_at`: Datetime threshold before which the job cannot be picked up (used for retry backoff delays).
* `created_at`, `started_at`, `finished_at`: Datetime tracking markers.

---

### Asynchronous Listener Contract ([`ShouldQueue`](file:///Users/andy/dev/shop-demo/src/Core/Events/ShouldQueue.php#L8-L23))

Any listener implementing [`ShouldQueue`](file:///Users/andy/dev/shop-demo/src/Core/Events/ShouldQueue.php#L8-L23) defines its retry and backoff behavior:

```php
namespace App\Listeners;

use App\Core\Events\Event;
use App\Core\Events\ListenerInterface;
use App\Core\Events\ShouldQueue;

class AsyncDemoListener implements ListenerInterface, ShouldQueue {
    public function handle(Event $event): void {
        // Heavy background logic
    }

    public function getTries(): int {
        return 3; // Maximum retry attempts before marking 'failed'
    }

    public function getRetryDelay(): int {
        return 1; // Base delay in minutes
    }

    public function useExponentialBackoff(): bool {
        return true; // Delays: 1m (attempt 1), 2m (attempt 2), 4m (attempt 3)
    }
}
```

---

### The Queue Worker ([`QueueWorkCommand`](file:///Users/andy/dev/shop-demo/src/Commands/QueueWorkCommand.php#L11-L180))

The queue worker is executed via:
```bash
php cli/console.php queue:work
```

#### Worker Operation & Safety Guarantees

1. **Process Concurrency Lock:** Acquires a non-blocking exclusive file lock on `logs/queue_work.lock` using `flock(LOCK_EX | LOCK_NB)`. If another worker is active, the process exits cleanly to prevent duplicate processing.
2. **Execution Time Limit (50-Second Threshold):** The worker loops through pending jobs, exiting after 50 seconds to avoid overlapping with 1-minute system cron executions.
3. **Batch Limit:** Processes up to 10 jobs per invocation cycle.
4. **Atomic Claiming:** Invokes `claimNextPending(now)` which atomically selects and updates the status to `'processing'` and records `started_at`.
5. **Payload Integrity Validation:** Safely unserializes the payload, verifying it inherits from [`Event`](file:///Users/andy/dev/shop-demo/src/Core/Events/Event.php) and that the handler class exists and implements [`ListenerInterface`](file:///Users/andy/dev/shop-demo/src/Core/Events/ListenerInterface.php). Corrupt payloads trigger an immediate [`UnrecoverableJobException`](file:///Users/andy/dev/shop-demo/src/Core/UnrecoverableJobException.php), marking the job as permanently failed without wasted retries.
6. **Retry with Exponential Backoff:** On error, if `attempts < maxTries`:
   $$\text{delay} = \text{retryDelay} \times 2^{(\text{attempts} - 1)}$$
   The job status is returned to `'pending'` with `available_at` set to $now + \text{delay}$. If attempts are exhausted, status is permanently set to `'failed'`.

```mermaid
sequenceDiagram
    autonumber
    participant Worker as QueueWorkCommand
    participant Lock as logs/queue_work.lock
    participant DB as JobRepository (jobs table)
    participant Container as App\Core\Container
    participant Handler as Listener (ShouldQueue)

    Worker->>Lock: flock(LOCK_EX | LOCK_NB)
    alt Lock Held by Another Worker
        Worker-->>Worker: Exit early (no overlap)
    else Lock Acquired
        loop Up to 10 jobs or 50s timeout
            Worker->>DB: claimNextPending(now)
            alt No Pending Jobs
                Worker-->>Worker: Break loop
            else Job Claimed
                Worker->>Worker: Unserialize payload
                Worker->>Container: get(handler_class)
                Container-->>Worker: Handler instance
                Worker->>Handler: handle($event)
                alt Success
                    Worker->>DB: update status='completed', finished_at=now
                else Exception
                    Worker->>Worker: Calculate backoff delay
                    alt attempts < maxTries
                        Worker->>DB: update status='pending', available_at=now+delay
                    else Max Attempts Reached
                        Worker->>DB: update status='failed', error=trace
                    end
                end
            end
        end
        Worker->>Lock: flock(LOCK_UN) & fclose()
    end
```

---

### Queue Maintenance ([`QueueCleanupCommand`](file:///Users/andy/dev/shop-demo/src/Commands/QueueCleanupCommand.php#L1-L45))

To prevent unlimited growth of the `jobs` table:
```bash
php cli/console.php queue:cleanup
```
Deletes completed and failed jobs older than the retention threshold configured in `config/config.php` (default: 7 days).

---

## 4. The Task Scheduler Subsystem

The task scheduler provides an automated mechanism to run CLI commands on recurring schedules without adding separate entries to the system crontab.

### Architecture Components

| Component | Path | Description |
|---|---|---|
| [`Scheduler`](file:///Users/andy/dev/shop-demo/src/Core/Scheduler.php#L9-L174) | `src/Core/Scheduler.php` | Core engine evaluating frequency rules, managing concurrency locks, and updating execution timestamps. |
| [`CommandInterface`](file:///Users/andy/dev/shop-demo/src/Commands/CommandInterface.php#L7-L33) | `src/Commands/CommandInterface.php` | Command contract requiring `execute(): int`, `getName()`, `getDescription()`, and `getSchedule(): ?string`. |
| [`ScheduledTaskRepository`](file:///Users/andy/dev/shop-demo/src/Repositories/ScheduledTaskRepository.php) | `src/Repositories/ScheduledTaskRepository.php` | Records and retrieves task execution history from the `scheduled_tasks` database table. |
| [`AdminSchedulerController`](file:///Users/andy/dev/shop-demo/src/Controllers/AdminSchedulerController.php#L21-L298) | `src/Controllers/AdminSchedulerController.php` | Admin UI and Web Cron HTTP endpoint handler. |

---

### Supported Schedule Frequencies

Commands declare their schedule by returning one of the following string literals from `getSchedule()`:

| Frequency Key | Evaluation Interval / Rule | Example Use Case |
|---|---|---|
| `'everyMinute'` | Elapsed time $\ge 59$ seconds | Background queue worker |
| `'everyFiveMinutes'` | Elapsed time $\ge 299$ seconds | Metric polling |
| `'everyFifteenMinutes'` | Elapsed time $\ge 899$ seconds | Cache pre-warming |
| `'everyThirtyMinutes'` | Elapsed time $\ge 1799$ seconds | Feed synchronization |
| `'hourly'` | Current hour $\ne$ last run hour (`date('Y-m-d H')`) | Cart abandonment recovery |
| `'twiceDaily'` | Elapsed time $\ge 43199$ seconds ($\approx 12$ hours) | Stock sync |
| `'daily'` | Current date $\ne$ last run date (`date('Y-m-d')`) | Log rotation, queue cleanup |
| `'weekdays'` | Current date $\ne$ last run date AND day $\le 5$ (Mon–Fri) | Business day reports |
| `'weekly'` | Week or Year changed (`date('W')`, `date('Y')`) | Image cleanup |
| `'monthly'` | Year-Month changed (`date('Y-m')`) | Monthly billing summaries |
| `'yearly'` | Year changed (`date('Y')`) | Annual archival |
| `null` | Never scheduled automatically | Manual/interactive commands |

---

### Active Scheduled Tasks

The system auto-discovers commands in `src/Commands/`. The active scheduled tasks in Demoshop are:

```
Command                   Schedule       Description
--------------------------------------------------------------------------------------
queue:work                everyMinute    Processes pending background jobs.
recover-carts             hourly         Scans abandoned carts & fires recovery events.
auth:cleanup-tokens       daily          Prunes expired user remember-me tokens.
queue:cleanup             daily          Cleans up completed/failed background jobs.
logs:rotate               daily          Rotates log files and purges logs past retention.
images:cleanup            weekly         Removes orphaned product image files.
```

---

### Execution Guards & Concurrency Control

When [`Scheduler::run()`](file:///Users/andy/dev/shop-demo/src/Core/Scheduler.php#L33-L128) executes:

1. **Database Backup/Restore Guard:** Checks for `sys_get_temp_dir() . '/demoshop_backup_restore.lock'`. If a backup or database restore is in progress, the scheduler aborts immediately to prevent read/write conflicts.
2. **Global Pause Toggle:** Checks the setting `scheduler_paused`. If set to `'1'`, the run is skipped.
3. **Per-Task Non-Blocking File Locks:** Each due command creates a lock file in `logs/scheduler_task_{safeName}.lock` with `flock(LOCK_EX | LOCK_NB)`. If a prior run of the same command is still executing, that specific command is skipped without blocking other due tasks.
4. **Execution & History Update:**
   - Command runs via `$command->execute()`.
   - On completion (or exception), [`ScheduledTaskRepository::updateLastRun`](file:///Users/andy/dev/shop-demo/src/Repositories/ScheduledTaskRepository.php#L22-L27) persists the UTC timestamp to `scheduled_tasks`.
   - Lock is released and file closed.

```mermaid
flowchart TD
    Start["Scheduler::run() invoked"] --> CheckBackupLock{"Backup/Restore lock exists?"}
    CheckBackupLock -- "Yes" --> AbortBackup["Log notice & abort run"]
    CheckBackupLock -- "No" --> CheckPause{"Is scheduler_paused == '1'?"}
    
    CheckPause -- "Yes" --> AbortPaused["Log notice & abort run"]
    CheckPause -- "No" --> IterateCommands["Iterate registered commands"]
    
    IterateCommands --> HasSchedule{"Has schedule and is due?"}
    HasSchedule -- "No" --> NextCmd{"More commands?"}
    HasSchedule -- "Yes" --> TryLock["Acquire flock(LOCK_EX | LOCK_NB) on task lockfile"]
    
    TryLock -- "Lock Busy" --> SkipCommand["Command already running - skip"]
    TryLock -- "Lock Acquired" --> ExecCommand["Execute command: $command->execute()"]
    
    ExecCommand --> UpdateHistory["Update last_run_at in scheduled_tasks"]
    UpdateHistory --> ReleaseLock["Release flock & close lockfile"]
    
    SkipCommand --> NextCmd
    ReleaseLock --> NextCmd
    NextCmd -- "Yes" --> IterateCommands
    NextCmd -- "No" --> End["Scheduler execution complete"]
```

---

## 5. Triggering Scheduled Tasks

### 1. System Cron (Recommended for Production)
Configure a single cron job on the host server to invoke the CLI console runner every minute:
```bash
* * * * * cd /path/to/demoshop && php cli/console.php schedule:run >> /dev/null 2>&1
```

### 2. Web Cron HTTP Trigger
For shared hosting environments where shell crontabs are unavailable, the scheduler can be triggered via HTTP:
```bash
curl -s "https://yourshop.com/admin/scheduler/cron?token=YOUR_CRON_SECURITY_TOKEN"
```
The token is managed under **Admin Panel → Scheduled Tasks** or in the `settings` table (`cron_security_token`). Requests with invalid or missing tokens receive an HTTP 403 response.

### 3. Administrative Dashboard (`/admin/scheduler`)
Store administrators can manage and inspect tasks via the web UI:
* **Task Overview Table:** Displays task name, frequency, humanized relative last run ("5 minutes ago"), next due time, and current due status badge.
* **Run Task Manually:** Triggers an individual task immediately (enforcing a safety guard to prevent running tasks ahead of schedule).
* **Run All Due Tasks:** Manually triggers all tasks currently due.
* **Pause / Resume Scheduler:** Toggles the global pause flag (`schedule:pause` / `schedule:resume`).
* **Console Output Drawer:** Captures and displays terminal STDOUT from manual runs.

---

## 6. Developer Guide: Creating Events & Scheduled Tasks

### Creating a New Event & Listener

#### Step 1: Create the Event Class
Create `src/Events/OrderShipped.php`:
```php
<?php
namespace App\Events;

use App\Core\Events\Event;

class OrderShipped extends Event {
    public function __construct(
        public int $orderId,
        public string $trackingNumber
    ) {}
}
```

#### Step 2: Create the Listener
Create `src/Listeners/SendShippingNotificationListener.php`. To execute asynchronously, implement [`ShouldQueue`](file:///Users/andy/dev/shop-demo/src/Core/Events/ShouldQueue.php#L8-L23):
```php
<?php
namespace App\Listeners;

use App\Core\Events\Event;
use App\Core\Events\ListenerInterface;
use App\Core\Events\ShouldQueue;
use App\Services\EmailServiceInterface;
use Psr\Log\LoggerInterface;

class SendShippingNotificationListener implements ListenerInterface, ShouldQueue {
    public function __construct(
        private EmailServiceInterface $emailService,
        private LoggerInterface $logger
    ) {}

    public function handle(Event $event): void {
        /** @var \App\Events\OrderShipped $event */
        $this->emailService->send(
            "customer@example.com",
            "Order Shipped",
            "Your tracking number is: " . $event->trackingNumber
        );
    }

    public function getTries(): int { return 3; }
    public function getRetryDelay(): int { return 2; }
    public function useExponentialBackoff(): bool { return true; }
}
```

#### Step 3: Register in [`config/services/events.php`](file:///Users/andy/dev/shop-demo/config/services/events.php)
```php
$dispatcher->addListener(
    \App\Events\OrderShipped::class,
    \App\Listeners\SendShippingNotificationListener::class // Queued automatically
);
```

#### Step 4: Dispatch in Domain Logic
```php
$dispatcher->dispatch(new \App\Events\OrderShipped($order->id, 'TRACK123456'));
```

---

### Creating a Scheduled Command

#### Step 1: Implement [`CommandInterface`](file:///Users/andy/dev/shop-demo/src/Commands/CommandInterface.php#L7-L33)
Create `src/Commands/PruneAbandonedSessionsCommand.php`:
```php
<?php
namespace App\Commands;

use Psr\Log\LoggerInterface;

class PruneAbandonedSessionsCommand implements CommandInterface {
    public function __construct(
        private LoggerInterface $logger
    ) {}

    public function getName(): string {
        return 'sessions:prune';
    }

    public function getDescription(): string {
        return 'Prunes expired guest sessions from the file system.';
    }

    public function getSchedule(): ?string {
        return 'daily'; // Runs once per day
    }

    public function execute(): int {
        $this->logger->info("Pruning old sessions...");
        // Execution logic
        return 0; // Return 0 for success
    }
}
```

#### Step 2: Auto-Discovery
No manual registration in a command list is required! The CLI console ([`cli/console.php`](file:///Users/andy/dev/shop-demo/cli/console.php#L64-L85)) and Admin Controller ([`AdminSchedulerController`](file:///Users/andy/dev/shop-demo/src/Controllers/AdminSchedulerController.php#L199-L220)) automatically discover all instantiable classes in `src/Commands/` implementing [`CommandInterface`](file:///Users/andy/dev/shop-demo/src/Commands/CommandInterface.php#L7-L33) and resolve their constructor dependencies through the DI container.

---

## 7. Useful CLI Commands Summary

```bash
# Execute all currently due scheduled tasks
php cli/console.php schedule:run

# Process pending background jobs from the queue
php cli/console.php queue:work

# Clean up completed and failed background jobs history
php cli/console.php queue:cleanup

# Pause all scheduled tasks
php cli/console.php schedule:pause

# Resume scheduled tasks
php cli/console.php schedule:resume

# Run a specific command manually
php cli/console.php recover-carts
php cli/console.php logs:rotate
```
