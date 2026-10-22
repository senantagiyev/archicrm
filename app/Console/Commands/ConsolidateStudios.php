<?php

namespace App\Console\Commands;

use App\Support\Studios\LegacyStudios;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Studiyalar silinməzdən ƏVVƏL (köçürmə `2026_10_22_500000_remove_multi_tenancy`
 * iş məlumatı olan 2+ studiya görüb dayananda) bir studiyanı saxlayıb qalanların
 * BÜTÜN sətirlərini silir.
 *
 * Defolt olaraq heç nə dəyişmir: `--dry-run` yalnız hesabat verir, onsuz da
 * təsdiq soruşulur (cavab verilməsə / qeyri-interaktiv rejimdə — «xeyr»).
 * `--force` təsdiqi keçir. Fayllar diskdə QALIR — yalnız siyahıya alınır.
 */
class ConsolidateStudios extends Command
{
    protected $signature = 'studios:consolidate
        {--keep= : Saxlanılacaq studiyanın id-si}
        {--dry-run : Yalnız nəyin silinəcəyini göstər}
        {--force : Təsdiq soruşmadan sil}';

    protected $description = 'Bir studiyanı saxlayır, qalan studiyaların bütün məlumatını silir (studiyaların tam silinməsindən əvvəl)';

    public function handle(): int
    {
        if (! LegacyStudios::present()) {
            $this->info('Studiyalar artıq silinib — birləşdiriləcək heç nə yoxdur.');

            return self::SUCCESS;
        }

        $tenants = LegacyStudios::tenants();
        $keep = (string) $this->option('keep');

        if (! ctype_digit($keep) || ! array_key_exists((int) $keep, $tenants)) {
            $this->error('--keep=<id> mövcud studiyanın id-si olmalıdır.');
            $this->listTenants($tenants);

            return self::INVALID;
        }

        $keep = (int) $keep;
        $others = array_values(array_diff(array_keys($tenants), [$keep]));

        $this->listTenants($tenants, $keep);

        if ($others === []) {
            $this->info('Başqa studiya yoxdur — silinəcək heç nə yoxdur.');

            return self::SUCCESS;
        }

        $counts = LegacyStudios::rowCounts($others);

        $this->newLine();
        $this->line('Silinəcək sətirlər (studiyalar: #'.implode(', #', $others).'):');
        $this->table(
            ['Cədvəl', 'Sətir'],
            collect($counts)->map(fn (int $count, string $table) => [$table, $count])->values()->all()
                ?: [['—', 0]],
        );
        $this->line('Əlavə olaraq: həmin studiyaların qeydləri (tenants), silinən işçi/portal hesablarının bildirişləri; layihələrə bağlı çat, brif cavabları, üzvlüklər FK cascade ilə silinir.');

        $files = LegacyStudios::files($others);

        if ($files !== []) {
            $this->newLine();
            $this->warn(count($files).' fayl diskdə QALIR (əl ilə silmək olar):');

            foreach ($files as $file) {
                $this->line('  '.$file);
            }
        }

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->info('Sınaq rejimi (--dry-run): heç nə silinmədi.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Yuxarıdakı məlumat BİRDƏFƏLİK silinsin?', false)) {
            $this->info('Ləğv edildi — heç nə silinmədi.');

            return self::SUCCESS;
        }

        $deleted = DB::transaction(fn (): array => LegacyStudios::purge($others, $keep));

        $this->table(
            ['Cədvəl', 'Silindi'],
            collect($deleted)->map(fn (int $count, string $table) => [$table, $count])->values()->all() ?: [['—', 0]],
        );
        $this->info('Hazırdır. İndi `php artisan migrate` ilə studiyaları silən köçürməni işlədin.');

        return self::SUCCESS;
    }

    /** @param  array<int, array{name: string, slug: string}>  $tenants */
    private function listTenants(array $tenants, ?int $keep = null): void
    {
        $data = LegacyStudios::businessCountsByTenant();

        $this->table(
            ['Id', 'Studiya', 'İş məlumatı (sətir)', ''],
            collect($tenants)->map(fn (array $tenant, int $id) => [
                $id,
                $tenant['name'],
                array_sum($data[$id] ?? []),
                $keep === null ? '' : ($id === $keep ? 'SAXLANILIR' : 'silinir'),
            ])->values()->all(),
        );
    }
}
