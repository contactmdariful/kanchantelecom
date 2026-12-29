<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Writes a compressed copy of the whole database to storage/app/backups
 * (never web accessible). The deploy script runs it before every migration,
 * so there is always a copy from just before a schema change.
 */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep=15 : How many copies to keep}';

    protected $description = 'Save a compressed database backup on the server';

    public function handle(): int
    {
        $db = config('database.connections.'.config('database.default'));
        $dir = storage_path('app/backups');
        if (! is_dir($dir) && ! mkdir($dir, 0700, true)) {
            $this->error('Could not create the backup folder.');

            return self::FAILURE;
        }

        $tool = trim((string) shell_exec('command -v mysqldump || command -v mariadb-dump'));
        if ($tool === '') {
            $this->error('mysqldump is not available on this server.');

            return self::FAILURE;
        }

        // Credentials go in a private file, never on the command line.
        $option = fn (string $v) => '"'.addcslashes($v, "\"\\").'"';
        $cnf = tempnam(sys_get_temp_dir(), 'bk');
        chmod($cnf, 0600);
        file_put_contents($cnf, "[client]\nuser=".$option((string) $db['username'])."\npassword=".$option((string) $db['password'])
            ."\nhost=".$option((string) $db['host'])."\nport=".(int) $db['port']."\n"
            .(! empty($db['unix_socket']) ? 'socket='.$option($db['unix_socket'])."\n" : ''));

        $file = $dir.'/db-'.now('Asia/Dhaka')->format('Ymd-His').'.sql.gz';
        $command = sprintf('set -o pipefail; %s --defaults-extra-file=%s --single-transaction --skip-lock-tables --default-character-set=utf8mb4 %s | gzip > %s',
            escapeshellarg($tool), escapeshellarg($cnf), escapeshellarg((string) $db['database']), escapeshellarg($file));
        exec('bash -c '.escapeshellarg($command), $out, $code);
        @unlink($cnf);

        if ($code !== 0 || ! is_file($file) || filesize($file) < 200) {
            @unlink($file);
            $this->error('The database backup failed.');

            return self::FAILURE;
        }
        chmod($file, 0600);

        $copies = glob($dir.'/db-*.sql.gz');
        rsort($copies);
        foreach (array_slice($copies, max(1, (int) $this->option('keep'))) as $old) {
            @unlink($old);
        }

        $this->info('Database backup saved: '.basename($file).' ('.round(filesize($file) / 1024).' KB)');

        return self::SUCCESS;
    }
}
