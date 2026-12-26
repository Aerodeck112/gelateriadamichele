<?php

namespace App\Console\Commands;

use App\Domain\Content\Services\PageService;
use App\Domain\Crm\Services\InquiryService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sarcinile periodice ale aplicației, într-o singură comandă pentru cron-ul cPanel (la 5 minute):
 *
 *   php /home/UTILIZATOR/app-private/artisan gdm:cron
 *
 * Blocare exclusivă pe fișier (flock): dacă o rulare anterioară nu s-a terminat, rularea nouă iese imediat fără să facă nimic.
 * Blocarea se eliberează automat și dacă procesul este oprit forțat, deci nu rămân blocări „agățate”.
 */
class GdmCron extends Command
{
    protected $signature = 'gdm:cron
        {--stare : Afișează doar rezultatul ultimei rulări, fără să execute nimic}
        {--retentie= : Numărul de luni pentru retenția cererilor închise (implicit CRM_RETENTIE_LUNI din .env; 0 sau gol = dezactivat)}
        {--intarziere=0 : Doar pentru teste: secunde de așteptare cu blocarea ținută}';

    protected $description = 'Sarcini periodice: publicări programate, retrimitere notificări, retenție CRM, curățarea cache-ului expirat.';

    public function handle(PageService $pages, InquiryService $inquiries): int
    {
        $stateFile = storage_path('app/private/cron-ultima-rulare.json');
        if ($this->option('stare')) {
            if (! is_file($stateFile)) {
                $this->warn('Cron-ul nu a rulat încă pe această instalare.');

                return self::FAILURE;
            }
            $this->line(file_get_contents($stateFile));

            return self::SUCCESS;
        }

        // În timpul unei actualizări (mod mentenanță pornit de instalare/actualizare.php) nu se execută nimic.
        if (is_file(storage_path('framework/gdm-mentenanta'))) {
            $this->line('Actualizare în curs (mod mentenanță): rularea este omisă.');

            return self::SUCCESS;
        }

        $lockFile = storage_path('framework/gdm-cron.lock');
        $lock = fopen($lockFile, 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->line('O altă rulare gdm:cron este în curs: rularea este omisă.');

            return self::SUCCESS;
        }

        $started = microtime(true);
        $results = [];
        $failed = false;
        try {
            if (($wait = (int) $this->option('intarziere')) > 0) {
                sleep(min($wait, 120));
            }
            $months = (int) ($this->option('retentie') ?? env('CRM_RETENTIE_LUNI', 0));
            $tasks = [
                'publicari_programate' => fn () => $pages->publishDue(),
                'notificari_retrimise' => fn () => $inquiries->retryPending(),
                // Anonimizarea este ireversibilă: rulează numai dacă perioada de retenție a fost stabilită explicit.
                'cereri_anonimizate' => fn () => $months > 0 ? $inquiries->applyRetention($months) : 'dezactivat (CRM_RETENTIE_LUNI nesetat)',
                'cache_expirat_sters' => fn () => $this->pruneFileCache(),
            ];
            foreach ($tasks as $name => $task) {
                try {
                    $results[$name] = $task();
                } catch (Throwable $e) {
                    $failed = true;
                    $results[$name] = 'EROARE: '.class_basename($e);
                    report($e);
                }
                $this->line(sprintf('%-22s %s', $name.':', is_int($results[$name]) ? $results[$name] : $results[$name]));
            }
            $state = ['ultima_rulare' => now()->toIso8601String(), 'durata_secunde' => round(microtime(true) - $started, 3),
                'reusit' => ! $failed, 'rezultate' => $results];
            file_put_contents($stateFile.'.tmp', json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            rename($stateFile.'.tmp', $stateFile);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Driverul „file” nu șterge singur intrările expirate. Primele 10 caractere ale fiecărui fișier sunt momentul expirării.
     * Se parcurg cel mult 5000 de fișiere pe rulare, ca execuția să rămână scurtă pe hosting partajat.
     */
    private function pruneFileCache(): int
    {
        if (config('cache.default') !== 'file') {
            return 0;
        }
        $dir = config('cache.stores.file.path');
        if (! $dir || ! is_dir($dir)) {
            return 0;
        }
        [$deleted, $seen, $now] = [0, 0, time()];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname()); // reușește doar dacă directorul a rămas gol
                continue;
            }
            if ($file->getFilename() === '.gitignore' || ++$seen > 5000) {
                continue;
            }
            $expires = @file_get_contents($file->getPathname(), false, null, 0, 10);
            if ($expires !== false && ctype_digit($expires) && (int) $expires <= $now) {
                $deleted += @unlink($file->getPathname()) ? 1 : 0;
            }
        }

        return $deleted;
    }
}
