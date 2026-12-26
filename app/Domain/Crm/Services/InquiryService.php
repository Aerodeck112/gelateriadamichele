<?php

namespace App\Domain\Crm\Services;

use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Models\Inquiry;
use App\Mail\InquiryReceived;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class InquiryService
{
    public const STATUSES = ['nou' => 'Cerere nouă', 'contactat' => 'Contactat', 'ofertat' => 'Ofertat', 'confirmat' => 'Confirmat', 'finalizat' => 'Finalizat', 'pierdut' => 'Pierdut'];
    public const MAX_ATTEMPTS = 6;

    /**
     * Salvează cererea ÎNAINTE de orice notificare. Aceeași cheie de idempotență întoarce aceeași cerere.
     *
     * @return array{inquiry: Inquiry, created: bool}
     */
    public function submit(array $data, string $idempotencyKey): array
    {
        if ($existing = Inquiry::where('idempotency_key', $idempotencyKey)->first()) {
            return ['inquiry' => $existing, 'created' => false];
        }
        try {
            $inquiry = DB::transaction(function () use ($data, $idempotencyKey) {
                $customer = Customer::whereNull('anonymized_at')->where('email', $data['email'])->first()
                    ?? Customer::create(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null]);
                if (! empty($data['marketing_consent']) && ! $customer->marketing_consent) {
                    $customer->update(['marketing_consent' => true, 'marketing_consent_at' => now()]);
                }
                $inquiry = Inquiry::create([
                    'reference' => 'TMP-'.substr($idempotencyKey, 0, 15), 'idempotency_key' => $idempotencyKey, 'customer_id' => $customer->id,
                    'type' => $data['type'], 'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                    'message' => $data['message'] ?? null, 'event_type' => $data['event_type'] ?? null, 'event_date' => $data['event_date'] ?? null,
                    'event_city' => $data['event_city'] ?? null, 'guests' => $data['guests'] ?? null, 'preferences' => $data['preferences'] ?? null,
                    'marketing_consent' => ! empty($data['marketing_consent']), 'notification_next_at' => now(),
                ]);
                $inquiry->update(['reference' => sprintf('GDM-%s-%05d', now()->format('y'), $inquiry->id)]);
                $inquiry->activities()->create(['type' => 'sistem', 'body' => 'Cerere primită prin formularul de pe site.']);

                return $inquiry;
            });
        } catch (UniqueConstraintViolationException) {
            return ['inquiry' => Inquiry::where('idempotency_key', $idempotencyKey)->firstOrFail(), 'created' => false];
        }

        return ['inquiry' => $inquiry, 'created' => true];
    }

    /**
     * Notificare prin e-mail, o singură dată pe cerere. Eșecul SMTP nu pierde cererea: se reîncearcă din cron,
     * cu pauză progresivă. Rezervarea atomică a rândului împiedică trimiterile duble.
     */
    public function notify(Inquiry $inquiry): bool
    {
        $inquiry->refresh(); // valorile implicite din baza de date (încercări = 0) trebuie citite înainte de revendicare
        $claimed = Inquiry::whereKey($inquiry->id)->whereIn('notification_status', ['in_asteptare', 'esuat'])
            ->where('notification_attempts', $inquiry->notification_attempts)
            ->update(['notification_status' => 'se_trimite', 'notification_attempts' => $inquiry->notification_attempts + 1]);
        if (! $claimed) {
            return false;
        }
        $attempts = $inquiry->notification_attempts + 1;
        try {
            $to = config('mail.notify_to') ?: config('mail.from.address');
            Mail::to($to)->send(new InquiryReceived($inquiry));
            $inquiry->forceFill(['notification_status' => 'trimis', 'notification_attempts' => $attempts, 'notification_error' => null, 'notification_next_at' => null])->save();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Notificare cerere eșuată', ['reference' => $inquiry->reference, 'error' => class_basename($e)]);
            $inquiry->forceFill([
                'notification_status' => 'esuat', 'notification_attempts' => $attempts,
                'notification_error' => mb_substr(class_basename($e).': '.$e->getMessage(), 0, 480),
                'notification_next_at' => $attempts >= self::MAX_ATTEMPTS ? null : now()->addMinutes(5 * 2 ** ($attempts - 1)),
            ])->save();

            return false;
        }
    }

    public function retryPending(): int
    {
        $sent = 0;
        Inquiry::whereIn('notification_status', ['in_asteptare', 'esuat'])->whereNotNull('notification_next_at')
            ->where('notification_next_at', '<=', now())->where('notification_attempts', '<', self::MAX_ATTEMPTS)
            ->orderBy('id')->limit(20)->get()->each(function (Inquiry $i) use (&$sent) {
                $sent += $this->notify($i) ? 1 : 0;
            });

        return $sent;
    }

    public function changeStatus(Inquiry $inquiry, string $status, ?int $userId, ?string $lostReason = null): void
    {
        abort_unless(isset(self::STATUSES[$status]), 422);
        $from = $inquiry->status;
        $inquiry->update(['status' => $status, 'lost_reason' => $status === 'pierdut' ? $lostReason : null]);
        $inquiry->activities()->create(['user_id' => $userId, 'type' => 'stare', 'body' => self::STATUSES[$from].' → '.self::STATUSES[$status].($lostReason ? " ({$lostReason})" : '')]);
    }

    /** Anonimizare autorizată: păstrează statistica (tip, dată, stare), elimină datele personale. */
    public function anonymize(Inquiry $inquiry): void
    {
        DB::transaction(function () use ($inquiry) {
            $inquiry->update([
                'name' => 'Anonimizat', 'email' => 'anonimizat@invalid', 'phone' => null, 'message' => null, 'preferences' => null,
                'event_city' => null, 'anonymized_at' => now(),
            ]);
            $inquiry->activities()->whereIn('type', ['nota', 'apel', 'email'])->update(['body' => null]);
            $inquiry->activities()->create(['user_id' => auth()->id(), 'type' => 'sistem', 'body' => 'Date personale anonimizate.']);
            $customer = $inquiry->customer;
            if ($customer && ! $customer->inquiries()->whereNull('anonymized_at')->exists()) {
                $customer->update(['name' => 'Anonimizat', 'email' => null, 'phone' => null, 'notes' => null, 'marketing_consent' => false, 'anonymized_at' => now()]);
            }
        });
    }

    /** Retenție configurabilă: anonimizează cererile închise mai vechi de N luni. */
    public function applyRetention(int $months): int
    {
        $n = 0;
        Inquiry::whereNull('anonymized_at')->whereIn('status', ['finalizat', 'pierdut'])
            ->where('updated_at', '<', now()->subMonths($months))->limit(200)->get()
            ->each(function (Inquiry $i) use (&$n) {
                $this->anonymize($i);
                $n++;
            });

        return $n;
    }
}
