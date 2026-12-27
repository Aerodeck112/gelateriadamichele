<?php

namespace App\Domain\Sales\Services;

use App\Domain\Sales\Models\CashRegister;
use App\Domain\Sales\Models\Device;
use App\Domain\Sales\Models\DeviceActivationCode;
use App\Domain\Sales\Models\PluMapping;
use App\Support\Dec;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tabletele Android ale caselor de marcat: coduri de activare, tokenuri, catalogul afișat pe tabletă.
 * Codurile și tokenurile nu se păstrează și nu se jurnalizează în clar; în bază există doar amprentele lor.
 */
class DeviceService
{
    public const CODE_MINUTES = 15;
    public const VAT_GROUPS = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
    public const PAYMENTS = ['numerar' => 'Numerar', 'card' => 'Card'];

    public static function hashCode(string $code): string
    {
        return hash_hmac('sha256', preg_replace('/\D/', '', $code), (string) config('app.key'));
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Generează un cod nou de 8 cifre; codurile nefolosite ale aceleiași case devin invalide. Codul se întoarce o singură dată. */
    public function generateCode(CashRegister $register, ?int $userId): array
    {
        return DB::transaction(function () use ($register, $userId) {
            DeviceActivationCode::where('cash_register_id', $register->id)->whereNull('used_at')->delete();
            $code = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
            $row = DeviceActivationCode::create([
                'cash_register_id' => $register->id, 'code_hash' => self::hashCode($code),
                'expires_at' => now()->addMinutes(self::CODE_MINUTES), 'created_by' => $userId,
            ]);

            return ['code' => $code, 'row' => $row];
        });
    }

    /**
     * Schimbă codul pe un token de dispozitiv. Întoarce null pentru cod greșit, expirat sau deja folosit (fără a spune care).
     *
     * @return array{device: Device, token: string}|null
     */
    public function activate(string $code, string $name, ?string $model, ?string $appVersion): ?array
    {
        $hash = self::hashCode($code);

        return DB::transaction(function () use ($hash, $name, $model, $appVersion) {
            $row = DeviceActivationCode::where('code_hash', $hash)->whereNull('used_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $row || ! hash_equals($row->code_hash, $hash)) {
                return null;
            }
            $token = Str::random(64);
            $device = Device::create([
                'cash_register_id' => $row->cash_register_id, 'name' => $name, 'model' => $model, 'app_version' => $appVersion,
                'token_hash' => self::hashToken($token), 'activated_at' => now(), 'last_seen_at' => now(),
            ]);
            $row->update(['used_at' => now(), 'device_id' => $device->id]);

            return ['device' => $device, 'token' => $token];
        });
    }

    public function findByToken(string $token): ?Device
    {
        $hash = self::hashToken($token);
        $device = Device::where('token_hash', $hash)->first();

        return $device && hash_equals($device->token_hash, $hash) ? $device : null;
    }

    public function revoke(Device $device, ?int $userId): void
    {
        if (! $device->isRevoked()) {
            $device->update(['revoked_at' => now(), 'revoked_by' => $userId]);
        }
    }

    /** Mapările valabile pentru casă (cea proprie casei înlocuiește mapare comună cu același PLU). */
    public function mappings(CashRegister $register)
    {
        return PluMapping::with('item')
            ->where(fn ($q) => $q->where('cash_register_id', $register->id)->orWhereNull('cash_register_id'))
            ->orderByRaw('cash_register_id IS NULL')->get()->unique('plu');
    }

    /** Catalogul tabletei: doar PLU-urile active ale casei care au preț și grupă de TVA. Sumele sunt în bani. */
    public function catalog(CashRegister $register): array
    {
        $register->loadMissing('location');
        $products = $this->mappings($register)
            ->filter(fn (PluMapping $m) => $m->active && $m->price !== null && $m->vat_group !== null)
            ->sortBy(fn (PluMapping $m) => sprintf('%010d|%s|%s', $m->sort, $m->category, $m->plu))
            ->map(fn (PluMapping $m) => [
                'plu' => $m->plu, 'nume' => $m->display_name ?: (string) $m->item?->name, 'pret_bani' => Dec::toBani($m->price),
                'grupa_tva' => $m->vat_group, 'categorie' => $m->category, 'culoare' => $m->color,
            ])->values()->all();
        $body = [
            'casa' => ['id' => $register->id, 'nume' => $register->serial],
            'locatie' => ['id' => $register->location->id, 'nume' => $register->location->name],
            'produse' => $products,
            'plati' => collect(self::PAYMENTS)->map(fn ($name, $code) => ['cod' => $code, 'nume' => $name])->values()->all(),
        ];

        return ['versiune' => substr(hash('sha256', json_encode($body)), 0, 16)] + $body;
    }
}
