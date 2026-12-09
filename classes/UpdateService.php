<?php
declare(strict_types=1);

final class UpdateService
{
    private string $root;
    private string $storage;

    public function __construct()
    {
        $this->root = realpath(__DIR__.'/..') ?: dirname(__DIR__);
        $this->storage = $this->root.'/storage';
    }

    public function requirements(): array
    {
        return [
            'ziparchive'=>class_exists('ZipArchive'),
            'writable_root'=>is_writable($this->root),
            'writable_storage'=>is_dir($this->storage) ? is_writable($this->storage) : false,
        ];
    }

    public function installUploadedPackage(array $file, int $adminId): array
    {
        $this->mkdir($this->storage);
        $handle=fopen($this->storage.'/update.lock','c');
        if(!$handle)throw new RuntimeException('قفل بروزرسانی ساخته نشد.');
        if(!flock($handle,LOCK_EX|LOCK_NB)){fclose($handle);throw new RuntimeException('بروزرسانی دیگری در حال اجراست.');}
        try{return $this->installPackage($file,$adminId);}
        finally{flock($handle,LOCK_UN);fclose($handle);}
    }

    private function installPackage(array $file, int $adminId): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('افزونه ZipArchive روی PHP فعال نیست. از پنل هاست آن را فعال کنید.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
            throw new RuntimeException('فایل ZIP به‌درستی آپلود نشد.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size < 1000 || $size > 64 * 1024 * 1024) {
            throw new RuntimeException('حجم بسته بروزرسانی نامعتبر است؛ سقف آپلود ۶۴ مگابایت است.');
        }
        if (strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'zip') {
            throw new RuntimeException('فقط فایل ZIP قابل نصب است.');
        }

        $token = date('Ymd-His').'-'.bin2hex(random_bytes(4));
        $stage = $this->storage.'/update-staging/'.$token;
        $backupDir = $this->storage.'/backups';
        $this->mkdir($stage);
        $this->mkdir($backupDir);

        try {
            $zip = new ZipArchive();
            if ($zip->open((string)$file['tmp_name']) !== true) {
                throw new RuntimeException('فایل ZIP قابل باز شدن نیست.');
            }
            try {
                $this->validateZip($zip);
                if (!$zip->extractTo($stage)) {
                    throw new RuntimeException('استخراج بسته بروزرسانی ناموفق بود.');
                }
            } finally {
                $zip->close();
            }

            $packageRoot = $this->detectPackageRoot($stage);
            $packageFile = $packageRoot.'/opg-package.json';
            if (!is_file($packageFile)) {
                throw new RuntimeException('این ZIP بسته معتبر بازی‌های دورهمی آنلاین نیست.');
            }
            $package = json_decode((string)file_get_contents($packageFile), true);
            if (!is_array($package) || ($package['package'] ?? '') !== 'online-party-games') {
                throw new RuntimeException('شناسه بسته بروزرسانی معتبر نیست.');
            }
            $newVersion = (string)($package['version'] ?? '');
            if (!preg_match('/^\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?$/', $newVersion)) {
                throw new RuntimeException('نسخه بسته معتبر نیست.');
            }
            if (version_compare($newVersion, APP_VERSION, '<=')) {
                throw new RuntimeException('نسخه بسته باید از نسخه نصب‌شده جدیدتر باشد.');
            }
            $minimum = (string)($package['min_version'] ?? '0.0.0');
            if (version_compare(APP_VERSION, $minimum, '<')) {
                throw new RuntimeException('برای نصب این بسته ابتدا باید حداقل به نسخه '.$minimum.' ارتقا دهید.');
            }
            foreach (($package['required_files'] ?? []) as $required) {
                $required = $this->safeRelativePath((string)$required);
                if (!is_file($packageRoot.'/'.$required)) {
                    throw new RuntimeException('بسته ناقص است: '.$required);
                }
            }

            $manifestName = $this->safeRelativePath((string)($package['manifest'] ?? 'build-manifest.json'));
            $buildManifest = $this->validateBuildManifest($packageRoot, $manifestName, $newVersion);

            $backup = $backupDir.'/files-before-'.$newVersion.'-'.$token.'.zip';
            $this->backupFiles($backup);
            $oldMaintenance = (string)setting('maintenance_mode', '0');
            $oldDbVersion = (string)setting('app_db_version', APP_VERSION);
            $newFiles = [];
            $maintenanceChanged = false;
            $migrationReport = [];

            try {
                save_setting('maintenance_mode', '1');
                $maintenanceChanged = true;
                app_log('شروع بروزرسانی امن: '.APP_VERSION.' -> '.$newVersion, 'update');

                // Migrations are additive and run before new application files become visible.
                $migration = $packageRoot.'/update/migrate.php';
                if (is_file($migration)) {
                    $runner = require $migration;
                    if (!is_callable($runner)) {
                        throw new RuntimeException('فایل مهاجرت بسته معتبر نیست.');
                    }
                    defined('OPG_LIVE_ROOT')||define('OPG_LIVE_ROOT',$this->root);
                    $migrationReport = (array)$runner(db(), APP_VERSION, $newVersion);
                }

                $this->copyPackage($packageRoot, $newFiles);
                $this->validateInstalledFiles($buildManifest, $manifestName);
                $this->verifyInstalledVersion($newVersion);

                save_setting('app_db_version', $newVersion);
                save_setting('maintenance_mode', $oldMaintenance);
                $maintenanceChanged = false;
                if (function_exists('opcache_reset')) {
                    @opcache_reset();
                }
                admin_log($adminId, 'package_update', json_encode([
                    'from'=>APP_VERSION,
                    'to'=>$newVersion,
                    'backup'=>basename($backup),
                    'migration'=>$migrationReport,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                app_log('بروزرسانی با موفقیت تمام شد: '.$newVersion, 'update');
                $this->pruneBackups($backupDir, 5);
            } catch (Throwable $error) {
                app_log($error, 'update_failed');
                try {
                    $this->restoreBackup($backup);
                    $this->removeNewFiles($newFiles);
                } catch (Throwable $restoreError) {
                    app_log($restoreError, 'update_rollback_failed');
                }
                try {
                    save_setting('app_db_version', $oldDbVersion);
                    if ($maintenanceChanged) {
                        save_setting('maintenance_mode', $oldMaintenance);
                    }
                } catch (Throwable $settingError) {
                    app_log($settingError, 'update_setting_restore_failed');
                }
                throw new RuntimeException('بروزرسانی کامل نشد و فایل‌ها به نسخه قبل بازگردانده شدند. تغییرات دیتابیس افزایشی و قابل اجرای مجدد هستند؛ جزئیات در خطایاب ثبت شد.');
            }

            return ['version'=>$newVersion, 'backup'=>$backup, 'migration'=>$migrationReport];
        } finally {
            $this->removeTree($stage);
        }
    }

    private function validateZip(ZipArchive $zip): void
    {
        if ($zip->numFiles < 1 || $zip->numFiles > 5000) {
            throw new RuntimeException('تعداد فایل‌های بسته نامعتبر است.');
        }
        $total = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            if (!$stat) {
                throw new RuntimeException('خواندن فهرست ZIP ناموفق بود.');
            }
            $name = $this->safeRelativePath((string)$stat['name'], true);
            $total += (int)($stat['size'] ?? 0);
            if ($total > 160 * 1024 * 1024) {
                throw new RuntimeException('حجم استخراج‌شده بسته بیش از حد مجاز است.');
            }
            $compressed = max(1, (int)($stat['comp_size'] ?? 1));
            if ((int)($stat['size'] ?? 0) > 2 * 1024 * 1024 && ((int)$stat['size'] / $compressed) > 200) {
                throw new RuntimeException('نسبت فشرده‌سازی غیرعادی در ZIP شناسایی شد.');
            }
            $opsys = 0;
            $attributes = 0;
            if ($zip->getExternalAttributesIndex($index, $opsys, $attributes)) {
                $type = ($attributes >> 16) & 0170000;
                if ($type === 0120000) {
                    throw new RuntimeException('پیوند نمادین داخل ZIP مجاز نیست.');
                }
            }
            if (preg_match('~(^|/)(?:\.env(?:\..*)?|config/local\.php)(?:$|/)~i', $name)) {
                throw new RuntimeException('بسته بروزرسانی نباید شامل تنظیمات خصوصی باشد.');
            }
        }
    }

    private function safeRelativePath(string $path, bool $allowDirectory = false): string
    {
        $path = str_replace('\\', '/', trim($path));
        $trimmed = $allowDirectory ? rtrim($path, '/') : $path;
        if ($trimmed === '' || str_starts_with($trimmed, '/') || str_contains($trimmed, "\0")
            || preg_match('~(^|/)\.\.(/|$)~', $trimmed) || preg_match('~^[A-Za-z]:/~', $trimmed)) {
            throw new RuntimeException('مسیر ناامن داخل بسته شناسایی شد.');
        }
        return $trimmed;
    }

    private function detectPackageRoot(string $stage): string
    {
        if (is_file($stage.'/opg-package.json')) {
            return $stage;
        }
        $entries = array_values(array_filter(scandir($stage) ?: [], static fn($entry) => !in_array($entry, ['.','..'], true)));
        if (count($entries) === 1 && is_dir($stage.'/'.$entries[0]) && is_file($stage.'/'.$entries[0].'/opg-package.json')) {
            return $stage.'/'.$entries[0];
        }
        throw new RuntimeException('ساختار پوشه‌های بسته بروزرسانی معتبر نیست.');
    }

    private function validateBuildManifest(string $packageRoot, string $manifestName, string $version): array
    {
        $manifestPath = $packageRoot.'/'.$manifestName;
        if (!is_file($manifestPath)) {
            throw new RuntimeException('فهرست صحت فایل‌های بسته پیدا نشد.');
        }
        $manifest = json_decode((string)file_get_contents($manifestPath), true);
        if (!is_array($manifest) || ($manifest['version'] ?? '') !== $version || !is_array($manifest['files'] ?? null)) {
            throw new RuntimeException('فهرست صحت فایل‌های بسته معتبر نیست.');
        }
        $listed = [];
        foreach ($manifest['files'] as $entry) {
            if (!is_array($entry)) {
                throw new RuntimeException('ردیف نامعتبر در فهرست صحت بسته وجود دارد.');
            }
            $relative = $this->safeRelativePath((string)($entry['path'] ?? ''));
            if ($relative === $manifestName || isset($listed[$relative])) {
                throw new RuntimeException('مسیر تکراری یا نامعتبر در فهرست صحت بسته وجود دارد.');
            }
            $file = $packageRoot.'/'.$relative;
            $expectedHash = strtolower((string)($entry['sha256'] ?? ''));
            if (!is_file($file) || is_link($file) || !preg_match('/^[a-f0-9]{64}$/', $expectedHash)
                || (int)($entry['size'] ?? -1) !== (int)filesize($file)
                || !hash_equals($expectedHash, hash_file('sha256', $file))) {
                throw new RuntimeException('صحت فایل بسته تأیید نشد: '.$relative);
            }
            $listed[$relative] = $entry;
        }

        $actual = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($packageRoot, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($packageRoot) + 1));
            if ($relative === $manifestName) {
                continue;
            }
            if ($this->privatePackagePath($relative)) {
                throw new RuntimeException('فایل خصوصی نباید در بسته وجود داشته باشد: '.$relative);
            }
            $actual[$relative] = true;
        }
        $missing = array_diff_key($actual, $listed);
        $extra = array_diff_key($listed, $actual);
        if ($missing || $extra) {
            throw new RuntimeException('فهرست صحت با محتوای واقعی ZIP تطابق ندارد.');
        }
        return $manifest;
    }

    private function backupFiles(string $target): void
    {
        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ساخت نسخه پشتیبان فایل‌ها ممکن نشد.');
        }
        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $path = $file->getPathname();
                $relative = str_replace('\\', '/', substr($path, strlen($this->root) + 1));
                if ($this->skipBackupPath($relative)) {
                    continue;
                }
                if (!$zip->addFile($path, $relative)) {
                    throw new RuntimeException('افزودن فایل به نسخه پشتیبان ناموفق بود.');
                }
            }
        } finally {
            $zip->close();
            if(is_file($target))@chmod($target,0600);
        }
    }

    private function skipBackupPath(string $relative): bool
    {
        return $relative === 'config/local.php'
            || str_starts_with($relative, 'config/.local-')
            || $relative === '.env'
            || str_starts_with($relative, '.env.')
            || str_starts_with($relative, '.git/')
            || str_starts_with($relative, 'storage/')
            || str_starts_with($relative, 'uploads/');
    }

    private function privatePackagePath(string $relative): bool
    {
        return $relative === 'config/local.php'
            || $relative === '.env'
            || str_starts_with($relative, '.env.')
            || str_starts_with($relative, '.git/')
            || (str_starts_with($relative, 'uploads/') && $relative !== 'uploads/.htaccess');
    }

    private function protectedPath(string $relative): bool
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        return $this->privatePackagePath($relative) || str_starts_with($relative, 'storage/');
    }

    private function copyPackage(string $packageRoot, array &$newFiles): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($packageRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $file) {
            $source = $file->getPathname();
            $relative = str_replace('\\', '/', substr($source, strlen($packageRoot) + 1));
            if ($this->protectedPath($relative)) {
                continue;
            }
            $destination = $this->root.'/'.$relative;
            if ($file->isDir()) {
                if (!is_dir($destination) && !@mkdir($destination, 0755, true) && !is_dir($destination)) {
                    throw new RuntimeException('ساخت پوشه ناموفق بود: '.$relative);
                }
                continue;
            }
            $parent = dirname($destination);
            if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
                throw new RuntimeException('ساخت مسیر ناموفق بود: '.$relative);
            }
            $existed = is_file($destination);
            $temporary = $destination.'.opg-new-'.bin2hex(random_bytes(3));
            if (!@copy($source, $temporary)) {
                throw new RuntimeException('کپی فایل ناموفق بود: '.$relative);
            }
            @chmod($temporary, 0644);
            if (!@rename($temporary, $destination)) {
                @unlink($temporary);
                throw new RuntimeException('جایگزینی فایل ناموفق بود: '.$relative);
            }
            if (!$existed) {
                $newFiles[] = $destination;
            }
        }
    }

    private function validateInstalledFiles(array $manifest, string $manifestName): void
    {
        foreach ($manifest['files'] as $entry) {
            $relative = $this->safeRelativePath((string)$entry['path']);
            if ($relative === $manifestName || $this->protectedPath($relative)) {
                continue;
            }
            $file = $this->root.'/'.$relative;
            if (!is_file($file) || !hash_equals((string)$entry['sha256'], hash_file('sha256', $file))) {
                throw new RuntimeException('اعتبارسنجی فایل نصب‌شده ناموفق بود: '.$relative);
            }
        }
    }

    private function verifyInstalledVersion(string $expected): void
    {
        $versionFile = $this->root.'/version.json';
        $data = is_file($versionFile) ? json_decode((string)file_get_contents($versionFile), true) : null;
        if (!is_array($data) || ($data['version'] ?? '') !== $expected) {
            throw new RuntimeException('نسخه فایل‌های نصب‌شده با بسته تطابق ندارد.');
        }
        foreach (['config/config.php','includes/bootstrap.php','admin/index.php','update/migrate.php'] as $required) {
            if (!is_file($this->root.'/'.$required)) {
                throw new RuntimeException('فایل حیاتی پس از بروزرسانی پیدا نشد: '.$required);
            }
        }
    }

    private function restoreBackup(string $backup): void
    {
        $zip = new ZipArchive();
        if ($zip->open($backup) !== true) {
            throw new RuntimeException('نسخه پشتیبان باز نشد.');
        }
        $temporary = $this->storage.'/rollback-'.bin2hex(random_bytes(4));
        $this->mkdir($temporary);
        try {
            $this->validateZip($zip);
            if (!$zip->extractTo($temporary)) {
                throw new RuntimeException('استخراج نسخه پشتیبان ناموفق بود.');
            }
        } finally {
            $zip->close();
        }
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $file) {
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($temporary) + 1));
                if ($this->protectedPath($relative)) {
                    continue;
                }
                $destination = $this->root.'/'.$relative;
                if ($file->isDir()) {
                    if (!is_dir($destination)) {
                        @mkdir($destination, 0755, true);
                    }
                } else {
                    $parent = dirname($destination);
                    if (!is_dir($parent)) {
                        @mkdir($parent, 0755, true);
                    }
                    if (!@copy($file->getPathname(), $destination)) {
                        throw new RuntimeException('بازگردانی فایل ناموفق بود: '.$relative);
                    }
                }
            }
        } finally {
            $this->removeTree($temporary);
        }
    }

    private function removeNewFiles(array $files): void
    {
        foreach (array_reverse($files) as $file) {
            if (is_file($file) && str_starts_with($file, $this->root.'/')) {
                @unlink($file);
            }
        }
    }

    private function pruneBackups(string $directory, int $keep): void
    {
        $files = glob($directory.'/files-before-*.zip') ?: [];
        usort($files, static fn(string $a, string $b): int => (filemtime($b) ?: 0) <=> (filemtime($a) ?: 0));
        foreach (array_slice($files, $keep) as $file) {
            @unlink($file);
        }
    }

    private function mkdir(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('ساخت پوشه موقت ممکن نشد.');
        }
    }

    private function removeTree(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($directory);
    }
}
