<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * Sauvegarde de la base MySQL / MariaDB (0.21.0), chaque nuit : « gap-AAAA-MM-JJ-HHMMSS.sql.gz » dans
 * config('gap.backup.path'), lisible par le compte du serveur seulement, gardée config('gap.backup.days') jours.
 * Le mot de passe passe par un fichier temporaire, jamais par la ligne de commande. Résultat (AppSetting « backup.last »)
 * affiché dans Sécurité. Remise en place : gunzip < fichier | mysql base.
 */
class BackupDatabase extends Command
{
    public const SETTING = 'backup.last';

    protected $signature = 'sauvegarde:base';

    protected $description = 'Sauvegarde la base de GAP hors du dossier de l\'application';

    public function handle(): int
    {
        try {
            $file = $this->dump();
        } catch (Throwable $e) {
            report($e);
            AppSetting::put(self::SETTING, ['at' => now()->toIso8601String(), 'ok' => false, 'message' => mb_substr($e->getMessage(), 0, 300)]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // Anciennes sauvegardes : effacées seulement après une sauvegarde réussie.
        $limit = now()->subDays(max(1, (int) config('gap.backup.days')))->getTimestamp();
        foreach (File::glob(dirname($file).'/gap-*.sql.gz') as $old) {
            if ($old !== $file && filemtime($old) < $limit) {
                File::delete($old);
            }
        }

        AppSetting::put(self::SETTING, ['at' => now()->toIso8601String(), 'ok' => true, 'size' => filesize($file)]);
        $this->info('Base sauvegardée : '.$file.' ('.intdiv(filesize($file), 1024).' Ko).');

        return self::SUCCESS;
    }

    private function dump(): string
    {
        $db = config('database.connections.'.config('database.default'));
        if (! in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Sauvegarde prévue pour MySQL ou MariaDB seulement.');
        }

        $folder = (string) config('gap.backup.path');
        File::ensureDirectoryExists($folder, 0700);
        $base = $folder.'/gap-'.now()->format('Y-m-d-His').'.sql';
        $options = tempnam(sys_get_temp_dir(), 'gap');

        try {
            chmod($options, 0600);
            $quote = fn (string $value) => '"'.addcslashes($value, '"\\').'"';
            File::put($options, "[client]\n".(filled($db['unix_socket'] ?? null) ? 'socket='.$quote($db['unix_socket']) : 'host='.$quote($db['host'])."\nport=".(int) $db['port'])
                ."\nuser=".$quote($db['username'])."\npassword=".$quote((string) $db['password'])."\n");
            touch($base);
            chmod($base, 0600);

            $result = Process::timeout(300)->run(['mysqldump', '--defaults-extra-file='.$options, '--single-transaction', '--quick',
                '--no-tablespaces', '--default-character-set=utf8mb4', '--result-file='.$base, $db['database']]);
            if ($result->failed()) {
                throw new RuntimeException('Sauvegarde de la base refusée : '.trim($result->errorOutput()));
            }
            if (! str_contains((string) file_get_contents($base, offset: max(0, filesize($base) - 200)), 'Dump completed')) {
                throw new RuntimeException('Sauvegarde de la base incomplète.');
            }

            return $this->compress($base);
        } finally {
            File::delete([$options, $base]);
        }
    }

    private function compress(string $base): string
    {
        $file = $base.'.gz';
        touch($file);
        chmod($file, 0600);
        $in = fopen($base, 'rb');
        $out = gzopen($file, 'wb6');
        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 19));
        }
        fclose($in);
        gzclose($out);

        return $file;
    }
}
