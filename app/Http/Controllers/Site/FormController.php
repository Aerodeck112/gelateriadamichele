<?php

namespace App\Http\Controllers\Site;

use App\Domain\Content\Models\Page;
use App\Domain\Content\Services\Site;
use App\Domain\Crm\Models\Inquiry;
use App\Domain\Crm\Services\InquiryService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class FormController extends Controller
{
    public function __construct(private Site $site, private InquiryService $inquiries)
    {
    }

    public function show(Request $request)
    {
        $type = $request->is('evenimente') ? 'eveniment' : 'contact';
        $path = $type === 'eveniment' ? '/evenimente' : '/contact';
        $title = $type === 'eveniment' ? 'Evenimente' : 'Contact';
        $sent = $request->session()->get('inquiry_reference');

        return response()->view('site.form', [
            'type' => $type, 'site' => $this->site, 'theme' => $this->site->theme(), 'org' => $this->site->get('organizatie'),
            'page' => Page::where('path', $path)->first()?->published?->content, 'sent' => $sent,
            // Cheia de idempotență se generează la afișarea formularului: retrimiterea aceluiași formular nu creează dubluri.
            'key' => old('idempotency_key', (string) Str::uuid()), 'stamp' => Crypt::encryptString((string) time()),
            'meta' => ['title' => $title, 'path' => $path, 'crumbs' => [[$title, $path]]],
        ]);
    }

    public function submit(Request $request)
    {
        $type = $request->is('evenimente') ? 'eveniment' : 'contact';
        $data = $request->validate([
            'idempotency_key' => 'required|uuid', 'name' => 'required|string|max:120', 'email' => 'required|email:rfc|max:190', 'phone' => 'nullable|string|max:40',
            'message' => ($type === 'contact' ? 'required' : 'nullable').'|string|max:4000',
            'event_type' => ($type === 'eveniment' ? 'required' : 'nullable').'|string|max:80',
            'event_date' => ($type === 'eveniment' ? 'required' : 'nullable').'|date|after:today',
            'event_city' => ($type === 'eveniment' ? 'required' : 'nullable').'|string|max:120',
            'guests' => ($type === 'eveniment' ? 'required' : 'nullable').'|integer|min:1|max:5000',
            'preferences' => 'nullable|string|max:2000', 'marketing_consent' => 'nullable', 'privacy' => 'accepted',
        ], ['privacy.accepted' => 'Este necesar să confirmați că ați citit politica de confidențialitate.'], [
            'name' => 'nume', 'message' => 'mesaj', 'event_type' => 'tipul evenimentului', 'event_date' => 'data evenimentului', 'event_city' => 'localitatea', 'guests' => 'numărul de invitați',
        ]);
        // Anti-spam fără servicii terțe: câmp-capcană și timp minim de completare. Boții primesc aceeași confirmare, fără salvare.
        $elapsed = 0;
        try {
            $elapsed = time() - (int) Crypt::decryptString((string) $request->input('stamp'));
        } catch (\Throwable) {
        }
        if ($request->filled('website') || $elapsed < 3 || $elapsed > 86400) {
            return redirect()->to($request->getPathInfo().'#formular')->with('inquiry_reference', 'GDM-'.now()->format('y').'-'.random_int(10000, 99999));
        }
        $result = $this->inquiries->submit($data + ['type' => $type, 'marketing_consent' => $request->boolean('marketing_consent')], $data['idempotency_key']);
        if ($result['created']) {
            $this->inquiries->notify($result['inquiry']); // eșecul SMTP nu afectează confirmarea; se reîncearcă din cron
        }

        return redirect()->to($request->getPathInfo().'#formular')->with('inquiry_reference', $result['inquiry']->reference)->with('inquiry_type', $type);
    }
}
