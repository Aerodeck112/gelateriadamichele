<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Crm\Models\Inquiry;
use App\Domain\Crm\Models\Offer;
use App\Domain\Crm\Services\InquiryService;
use App\Domain\Inventory\Services\StockService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Dec;
use Dompdf\Dompdf;
use Illuminate\Http\Request;

class InquiryController extends Controller
{
    public function __construct(private InquiryService $service)
    {
    }

    private function filtered(Request $request)
    {
        return Inquiry::query()
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('assigned'), fn ($q, $v) => $q->where('assigned_to', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when(trim((string) $request->query('q')), function ($q, $v) {
                $like = '%'.addcslashes($v, '%_\\').'%';
                $q->where(fn ($w) => $w->where('reference', 'like', $like)->orWhere('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('event_city', 'like', $like));
            });
    }

    public function index(Request $request)
    {
        return view('admin.inquiries.index', [
            'inquiries' => $this->filtered($request)->with('assignee')->orderByDesc('id')->paginate(30)->withQueryString(),
            'statuses' => InquiryService::STATUSES, 'users' => User::where('active', true)->orderBy('name')->get(),
        ]);
    }

    /** Export filtrat. Permisiune separată, verificată pe server; exportul este consemnat în istoric. */
    public function export(Request $request)
    {
        $rows = $this->filtered($request)->whereNull('anonymized_at')->orderBy('id')->get();
        Audit::log('cereri.export', null, ['filtre' => $request->query(), 'randuri' => $rows->count()]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Referință', 'Tip', 'Stare', 'Primită', 'Nume', 'E-mail', 'Telefon', 'Tip eveniment', 'Data evenimentului', 'Localitate', 'Invitați', 'Acord marketing'], ';', '"', '');
            foreach ($rows as $i) {
                fputcsv($out, array_map([StockController::class, 'csvSafe'], [
                    $i->reference, $i->type, InquiryService::STATUSES[$i->status], $i->created_at->format('Y-m-d H:i'), $i->name, $i->email, $i->phone,
                    $i->event_type, $i->event_date?->format('Y-m-d'), $i->event_city, $i->guests, $i->marketing_consent ? 'da' : 'nu',
                ]), ';', '"', '');
            }
            fclose($out);
        }, 'cereri-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Inquiry $inquiry)
    {
        return view('admin.inquiries.show', [
            'i' => $inquiry->load('activities.user', 'offers', 'customer.inquiries', 'assignee'),
            'statuses' => InquiryService::STATUSES, 'users' => User::where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Inquiry $inquiry)
    {
        abort_if($inquiry->anonymized_at, 422);
        $data = $request->validate([
            'status' => 'nullable|in:'.implode(',', array_keys(InquiryService::STATUSES)), 'lost_reason' => 'nullable|required_if:status,pierdut|string|max:255',
            'assigned_to' => 'nullable|exists:users,id', 'due_on' => 'nullable|date',
            'note' => 'nullable|string|max:5000', 'note_type' => 'nullable|in:nota,apel,email',
        ]);
        if (! empty($data['status']) && $data['status'] !== $inquiry->status) {
            $this->service->changeStatus($inquiry, $data['status'], $request->user()->id, $data['lost_reason'] ?? null);
        }
        if ($request->has('assigned_to') || $request->has('due_on')) {
            $inquiry->update(['assigned_to' => $data['assigned_to'] ?? null, 'due_on' => $data['due_on'] ?? null]);
        }
        if (! empty($data['note'])) {
            $inquiry->activities()->create(['user_id' => $request->user()->id, 'type' => $data['note_type'] ?? 'nota', 'body' => $data['note']]);
        }
        Audit::log('cerere.modificata', $inquiry, array_diff_key($data, ['note' => 1]));

        return back()->with('status', 'Salvat.');
    }

    public function offer(Request $request, Inquiry $inquiry)
    {
        abort_if($inquiry->anonymized_at, 422);
        $data = $request->validate([
            'lines' => 'required|array|min:1', 'lines.*.descriere' => 'required|string|max:255',
            'lines.*.cantitate' => 'required|numeric|gt:0', 'lines.*.pret_unitar' => 'required|numeric|min:0',
            'valid_until' => 'nullable|date|after_or_equal:today', 'notes' => 'nullable|string|max:2000',
        ]);
        $total = Dec::of(0);
        foreach ($data['lines'] as $l) {
            $total = $total->plus(Dec::of((string) $l['cantitate'])->multipliedBy(Dec::of((string) $l['pret_unitar'])));
        }
        $offer = $inquiry->offers()->create([
            'number' => StockService::nextNumber('OF'), 'lines' => array_values($data['lines']), 'total' => Dec::money($total),
            'valid_until' => $data['valid_until'] ?? null, 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id,
        ]);
        $inquiry->activities()->create(['user_id' => $request->user()->id, 'type' => 'oferta', 'body' => "Ofertă {$offer->number} generată: {$offer->total} lei."]);
        if (in_array($inquiry->status, ['nou', 'contactat'], true)) {
            $this->service->changeStatus($inquiry, 'ofertat', $request->user()->id);
        }
        Audit::log('oferta.generata', $offer, ['number' => $offer->number]);

        return back()->with('status', "Oferta {$offer->number} a fost generată.");
    }

    public function offerPdf(Offer $offer)
    {
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
        $pdf->loadHtml(view('admin.inquiries.offer-pdf', ['offer' => $offer->load('inquiry')])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="oferta-'.$offer->number.'.pdf"']);
    }

    public function retryNotification(Inquiry $inquiry)
    {
        $inquiry->update(['notification_attempts' => 0, 'notification_status' => 'in_asteptare']);

        return back()->with('status', $this->service->notify($inquiry->fresh()) ? 'Notificare trimisă.' : 'Trimiterea a eșuat din nou. Verificați setările SMTP.');
    }

    public function anonymize(Inquiry $inquiry)
    {
        $this->service->anonymize($inquiry);
        Audit::log('cerere.anonimizata', $inquiry, ['reference' => $inquiry->reference]);

        return back()->with('status', 'Datele personale au fost anonimizate.');
    }
}
