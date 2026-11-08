# backup-bundle for Symfony 7.4
- based on https://github.com/spatie/db-dumper

## 1. Installation
```bash
composer require kematjaya/backup-bundle
```

## 2. Configuration
Supported database drivers (`name`): `mysql`, `postgresql`, `mariadb`, `sqlite`.

```yaml
## config/packages/backup.yaml

backup:
    # dumper name: mysql | postgresql | mariadb | sqlite
    name: postgresql
    location: '%kernel.project_dir%/var/backup'

    # optional retention policy
    keep: 7              # keep at most N daily folders (null = unlimited)
    max_age_days: 30     # delete folders older than N days (null = never delete)

    # enterprise / reliability options
    timeout: 300         # process timeout in seconds (null = default 60s)
    dump_binary_path: null # custom binary path (e.g. /usr/bin, /usr/local/bin)
    include_tables: []   # specific tables to dump (empty = all)
    exclude_tables:      # tables to exclude from dump
        - messenger_messages

    # multi-connection support
    connection_name: null # specific Doctrine connection name (null = default)

    # security for BackupController
    security_role: null  # e.g. ROLE_ADMIN (null = open access)

    # compression options
    compression:
        enabled: true    # enable automatic compression after dump
        format: 'gzip'   # gzip (default, memory-efficient streaming) or zip
        level: 9         # compression level (1-9)
```

## 3. Web UI (Optional)
Mount the controller routes to view and download daily backup archives:
```yaml
# config/routes/backup.yaml
backup:
    resource: '@BackupBundle/Resources/config/routes.yaml'
```
Access via browser at `/view-backup-file.html`.

## 4. Console Usage
```bash
# standard dump
php bin/console database:dump

# with custom options
php bin/console database:dump --timeout=600 --exclude-table=cache_items --include-table=users
```

## 5. Event Subscribers / Listeners
The bundle dispatches three events:
- `BackupEvents::BEFORE_DUMP` (`BeforeDumpEvent`): before `dumpToFile()` executes.
- `BackupEvents::AFTER_DUMP` (`AfterDumpEvent`): after dump completes (listened by `CompressListener`).
- `BackupEvents::DUMP_FAILED` (`DumpFailedEvent`): when dump execution fails with an exception.

```php
namespace App\EventListener;

use Kematjaya\BackupBundle\Event\AfterDumpEvent;
use Kematjaya\BackupBundle\Event\DumpFailedEvent;
use Kematjaya\BackupBundle\Event\BackupEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class BackupNotificationSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            BackupEvents::AFTER_DUMP => 'onSuccess',
            BackupEvents::DUMP_FAILED => 'onFailure',
        ];
    }

    public function onSuccess(AfterDumpEvent $evt): void
    {
        // e.g. upload to S3, record log, send Slack notification
    }

    public function onFailure(DumpFailedEvent $evt): void
    {
        $exception = $evt->getException();
        // e.g. send alert to Sentry / Slack / Email
    }
}
```
