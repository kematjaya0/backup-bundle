# backup-bundle for Symfony 7.4
- based on https://github.com/spatie/db-dumper

1. installation
```bash
composer require kematjaya/backup-bundle
```

2. configuration
```yaml
## config/packages/backup.yaml

backup:
    name: postgresql
    location: '%kernel.project_dir%/var/backup'
    # optional retention: keep at most N daily folders (null = unlimited)
    keep: 7
    # optional retention: delete folders older than N days (null = never delete)
    max_age_days: 30
```

3. add route (optional for viewing/downloading backups)
```yaml
# config/routes/backup.yaml
backup:
    resource: '@BackupBundle/Resources/config/routes.yaml'
```
Visit `/view-backup-file.html` to view and download backup files.

4. usage
```bash
php bin/console database:dump
```

5. custom event listener / subscriber
```php
namespace App\EventListener;

use App\Repository\BackupRepository;
use Kematjaya\BackupBundle\Event\AfterDumpEvent;
use Kematjaya\BackupBundle\Event\BackupEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class BackupEventListener implements EventSubscriberInterface
{
    public function __construct(private BackupRepository $backupRepository)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            BackupEvents::AFTER_DUMP => "saveLog"
        ];
    }

    public function saveLog(AfterDumpEvent $evt): void
    {
        $this->backupRepository->create($evt->getFileName());
    }
}
```
