<?php

namespace App\Admin;

use App\Domain\Content\Models\Flavor;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Redirect;
use App\Domain\Content\Models\SeasonalTheme;
use App\Domain\Crm\Models\Customer;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\ItemUnitConversion;
use App\Domain\Inventory\Models\Supplier;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Locations\Models\Location;
use App\Domain\Sales\Models\CashRegister;
use App\Domain\Sales\Models\PluMapping;
use App\Domain\Sales\Services\DeviceService;

/** Definițiile ecranelor de nomenclator din panou (listă + formular generate din aceeași descriere). */
final class Resources
{
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** Calea unei redirecționări, adusă la forma comparabilă (fără domeniu propriu, fără „/” final). */
    public static function redirectPath(string $path): string
    {
        $path = trim($path);
        $own = rtrim((string) config('app.url'), '/');
        if ($own !== '' && str_starts_with($path, $own)) {
            $path = substr($path, strlen($own)) ?: '/';
        }
        if (! str_starts_with($path, '/')) {
            return $path; // adresă externă: nu poate forma o buclă internă
        }
        $path = strtok($path, '?#') ?: '/';

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    /** Refuză redirecționările către ele însele și buclele (A → B → … → A). Întoarce mesajul de eroare sau null. */
    public static function checkRedirect(array $data, $row): ?string
    {
        $from = self::redirectPath((string) ($data['from_path'] ?? ''));
        $to = self::redirectPath((string) ($data['to_path'] ?? ''));
        if (! str_starts_with($to, '/') && ! preg_match('#^https?://#i', $to)) {
            return 'Destinația trebuie să fie o cale care începe cu „/” sau o adresă completă (https://…).';
        }
        if ($from === $to) {
            return 'Sursa și destinația sunt identice: redirecționarea ar duce la ea însăși.';
        }
        $others = Redirect::when($row?->exists, fn ($q) => $q->where('id', '<>', $row->getKey()))->get()
            ->mapWithKeys(fn ($r) => [self::redirectPath($r->from_path) => self::redirectPath($r->to_path)]);
        $seen = [$from => true];
        for ($at = $to, $i = 0; $i < 50 && isset($others[$at]); $i++) {
            $at = $others[$at];
            if (isset($seen[$at])) {
                return 'Redirecționarea ar crea o buclă: destinația duce înapoi la „'.$at.'”.';
            }
            $seen[$at] = true;
        }

        return null;
    }

    public static function all(): array
    {
        $units = fn () => Unit::orderBy('code')->pluck('name', 'id')->all();
        $items = fn () => Item::orderBy('name')->pluck('name', 'id')->all();
        $locations = fn () => Location::orderBy('sort')->pluck('name', 'id')->all();
        $warehouses = fn () => Warehouse::orderBy('code')->pluck('name', 'id')->all();
        $media = fn () => Media::orderByDesc('id')->limit(300)->get()->mapWithKeys(fn ($m) => [$m->id => '#'.$m->id.' '.($m->alt ?: $m->original_name)])->all();
        $dec = 'numeric|min:0';

        return [
            'locatii' => [
                'model' => Location::class, 'title' => 'Locații', 'singular' => 'locație', 'permission' => 'locatii', 'order' => 'sort', 'public' => true,
                'scope_field' => 'id',
                'columns' => ['name' => 'Nume', 'address' => 'Adresă', 'public_status' => 'Site', 'commercial_status' => 'Activitate', 'schedule_confirmed' => 'Program confirmat'],
                'fields' => [
                    'name' => ['Nume', 'text', 'required|max:255'],
                    'slug' => ['Identificator URL', 'text', 'required|alpha_dash|max:120', 'hint' => 'ex. piata-teatrului — apare în adresa paginii'],
                    'address' => ['Adresă', 'text', 'nullable|max:255'],
                    'city' => ['Localitate', 'text', 'required|max:120'],
                    'landmarks' => ['Repere', 'textarea', 'nullable'],
                    'access_notes' => ['Acces', 'textarea', 'nullable'],
                    'latitude' => ['Latitudine', 'decimal', 'nullable|numeric|between:-90,90'],
                    'longitude' => ['Longitudine', 'decimal', 'nullable|numeric|between:-180,180'],
                    'coordinates_verified' => ['Coordonate validate la fața locului', 'checkbox', 'boolean', 'hint' => 'Coordonatele apar în datele structurate doar dacă sunt validate.'],
                    'phone' => ['Telefon', 'text', 'nullable|max:40'],
                    'email' => ['E-mail', 'email', 'nullable|email'],
                    'maps_url' => ['Link Google Maps (traseu)', 'url', 'nullable|url|max:500'],
                    'review_url' => ['Link recenzii', 'url', 'nullable|url|max:500'],
                    'public_status' => ['Vizibilitate pe site', 'select', 'required|in:ciorna,publicat', 'options' => ['ciorna' => 'Ciornă (ascuns)', 'publicat' => 'Publicat']],
                    'commercial_status' => ['Activitate comercială', 'select', 'required|in:neverificat,activ,inactiv', 'options' => ['neverificat' => 'Neverificat', 'activ' => 'Activ', 'inactiv' => 'Inactiv']],
                    'schedule_confirmed' => ['Programul săptămânal este confirmat', 'checkbox', 'boolean', 'hint' => 'Fără confirmare, site-ul afișează „Verifică programul”.'],
                    'season_start' => ['Sezon: de la', 'date', 'nullable|date'],
                    'season_end' => ['Sezon: până la', 'date', 'nullable|date'],
                    'historical_note' => ['Notă istorică (internă)', 'textarea', 'nullable'],
                    'sort' => ['Ordine', 'number', 'integer|min:0'],
                ],
                'search' => ['name', 'address'],
                'links' => [['admin.locations.hours', 'Program și excepții'], ['admin.locations.photos', 'Fotografii']],
            ],
            'arome' => [
                'model' => Flavor::class, 'title' => 'Arome', 'singular' => 'aromă', 'permission' => 'arome', 'order' => 'sort', 'public' => true,
                'columns' => ['name' => 'Nume', 'status' => 'Stare', 'allergens_verified' => 'Alergeni verificați', 'sort' => 'Ordine'],
                'fields' => [
                    'name' => ['Nume', 'text', 'required|max:255'],
                    'slug' => ['Identificator URL', 'text', 'required|alpha_dash|max:120'],
                    'description' => ['Descriere publică', 'textarea', 'nullable'],
                    'status' => ['Stare', 'select', 'required|in:ciorna,publicat', 'options' => ['ciorna' => 'Ciornă', 'publicat' => 'Publicat']],
                    'labels' => ['Etichete', 'tags', 'nullable', 'hint' => 'Separate prin virgulă.'],
                    'allergens' => ['Alergeni', 'tags', 'nullable', 'hint' => 'Separați prin virgulă. Apar public numai dacă sunt marcați ca verificați.'],
                    'allergens_verified' => ['Alergenii au fost verificați cu laboratorul', 'checkbox', 'boolean'],
                    'media_id' => ['Fotografie autentică', 'select', 'nullable|exists:media,id', 'options' => $media, 'empty' => '— fără —'],
                    'color' => ['Culoare cupă (scenă 3D)', 'color', 'required|regex:/^#[0-9a-fA-F]{6}$/'],
                    'accent' => ['Culoare de accent', 'color', 'required|regex:/^#[0-9a-fA-F]{6}$/'],
                    'texture' => ['Textură', 'select', 'required|in:neted,bucati,striat', 'options' => ['neted' => 'Neted', 'bucati' => 'Cu bucăți', 'striat' => 'Striat']],
                    'topping' => ['Topping', 'select', 'nullable|in:alune,fistic,ciocolata,fructe', 'options' => ['alune' => 'Alune', 'fistic' => 'Fistic', 'ciocolata' => 'Ciocolată', 'fructe' => 'Fructe'], 'empty' => '— fără —'],
                    'item_id' => ['Produs din gestiune (intern)', 'select', 'nullable|exists:items,id', 'options' => $items, 'empty' => '— nelegat —'],
                    'production_page_path' => ['Pagina de producție asociată', 'text', 'nullable|max:255', 'hint' => 'ex. /cum-producem#fistic'],
                    'sort' => ['Ordine', 'number', 'integer|min:0'],
                ],
                'search' => ['name'],
            ],
            'unitati' => [
                'model' => Unit::class, 'title' => 'Unități de măsură', 'singular' => 'unitate', 'permission' => 'nomenclator', 'order' => 'code',
                'columns' => ['code' => 'Cod', 'name' => 'Denumire', 'dimension' => 'Dimensiune'],
                'fields' => [
                    'code' => ['Cod', 'text', 'required|max:12'], 'name' => ['Denumire', 'text', 'required|max:255'],
                    'dimension' => ['Dimensiune', 'select', 'required|in:masa,volum,bucati', 'options' => ['masa' => 'Masă', 'volum' => 'Volum', 'bucati' => 'Bucăți']],
                ],
            ],
            'gestiuni' => [
                'model' => Warehouse::class, 'title' => 'Gestiuni', 'singular' => 'gestiune', 'permission' => 'nomenclator', 'order' => 'code',
                'columns' => ['code' => 'Cod', 'name' => 'Denumire', 'type' => 'Tip', 'active' => 'Activă'],
                'fields' => [
                    'code' => ['Cod', 'text', 'required|max:30'], 'name' => ['Denumire', 'text', 'required|max:255'],
                    'type' => ['Tip', 'select', 'required|in:laborator,depozit,vanzare', 'options' => ['laborator' => 'Laborator', 'depozit' => 'Depozit', 'vanzare' => 'Gestiune de vânzare']],
                    'location_id' => ['Locație', 'select', 'nullable|exists:locations,id', 'options' => $locations, 'empty' => '— fără (laborator/depozit) —'],
                    'active' => ['Activă', 'checkbox', 'boolean'],
                ],
            ],
            'furnizori' => [
                'model' => Supplier::class, 'title' => 'Furnizori', 'singular' => 'furnizor', 'permission' => 'nomenclator', 'order' => 'name',
                'columns' => ['name' => 'Denumire', 'tax_id' => 'CUI', 'active' => 'Activ'],
                'fields' => ['name' => ['Denumire', 'text', 'required|max:255'], 'tax_id' => ['CUI', 'text', 'nullable|max:30'], 'contact' => ['Contact', 'text', 'nullable|max:255'], 'active' => ['Activ', 'checkbox', 'boolean']],
                'search' => ['name', 'tax_id'],
            ],
            'articole' => [
                'model' => Item::class, 'title' => 'Articole', 'singular' => 'articol', 'permission' => 'nomenclator', 'order' => 'name',
                'columns' => ['sku' => 'Cod', 'name' => 'Denumire', 'type' => 'Tip', 'min_stock' => 'Prag minim', 'active' => 'Activ'],
                'fields' => [
                    'sku' => ['Cod', 'text', 'required|max:40'], 'name' => ['Denumire', 'text', 'required|max:255'],
                    'type' => ['Tip', 'select', 'required|in:materie_prima,ambalaj,semifabricat,produs_finit', 'options' => ['materie_prima' => 'Materie primă', 'ambalaj' => 'Ambalaj', 'semifabricat' => 'Semifabricat', 'produs_finit' => 'Produs finit']],
                    'base_unit_id' => ['Unitate de bază', 'select', 'required|exists:units,id', 'options' => $units, 'hint' => 'Stocul se ține în această unitate. Nu se mai schimbă după prima mișcare.'],
                    'min_stock' => ['Prag minim (unitate de bază)', 'decimal', 'nullable|'.$dec],
                    'allergens' => ['Alergeni', 'tags', 'nullable'], 'allergens_verified' => ['Alergeni verificați', 'checkbox', 'boolean'],
                    'active' => ['Activ', 'checkbox', 'boolean'],
                ],
                'search' => ['name', 'sku'],
            ],
            'conversii' => [
                'model' => ItemUnitConversion::class, 'title' => 'Conversii de unități', 'singular' => 'conversie', 'permission' => 'nomenclator', 'order' => 'item_id',
                'columns' => ['item_id' => 'Articol', 'unit_id' => 'Unitate', 'factor' => 'Factor', 'validated_by' => 'Validat de'],
                'fields' => [
                    'item_id' => ['Articol', 'select', 'required|exists:items,id', 'options' => $items],
                    'unit_id' => ['Unitate', 'select', 'required|exists:units,id', 'options' => $units],
                    'factor' => ['1 unitate = câte unități de bază', 'decimal', 'required|numeric|gt:0', 'hint' => 'Exemplu: 1 l de lapte = 1,03 kg numai dacă densitatea a fost validată.'],
                    'validated_by' => ['Validat de', 'text', 'required|max:255'],
                ],
            ],
            'case' => [
                'model' => CashRegister::class, 'title' => 'Case de marcat', 'singular' => 'casă', 'permission' => 'case', 'order' => 'serial', 'scope_field' => 'location_id',
                'columns' => ['serial' => 'Serie', 'model' => 'Model', 'location_id' => 'Locație', 'mode' => 'Mod de lucru', 'status' => 'Stare'],
                'fields' => [
                    'location_id' => ['Locație', 'select', 'required|exists:locations,id', 'options' => $locations],
                    'warehouse_id' => ['Gestiune descărcată', 'select', 'required|exists:warehouses,id', 'options' => $warehouses],
                    'model' => ['Model', 'text', 'nullable|max:255'], 'serial' => ['Serie', 'text', 'required|max:60'],
                    'fiscal_id' => ['Identificator fiscal', 'text', 'nullable|max:60'],
                    'status' => ['Stare', 'select', 'required|in:activa,inactiva,service', 'options' => ['activa' => 'Activă', 'inactiva' => 'Inactivă', 'service' => 'În service']],
                    'mode' => ['Mod de lucru', 'select', 'required|in:manual,import', 'options' => ['manual' => 'Manual (introducere Z)', 'import' => 'Import CSV'], 'hint' => 'Modul „conectat” va fi disponibil doar după instalarea unui adaptor hardware testat la locație.'],
                ],
            ],
            'plu' => [
                'model' => PluMapping::class, 'title' => 'Mapare PLU → produs', 'singular' => 'mapare', 'permission' => 'case', 'order' => 'plu',
                'columns' => ['plu' => 'PLU', 'item_id' => 'Produs', 'base_quantity_per_unit' => 'Cantitate / unitate vândută', 'cash_register_id' => 'Casă', 'price' => 'Preț', 'active' => 'Pe tabletă'],
                'fields' => [
                    'cash_register_id' => ['Casă', 'select', 'nullable|exists:cash_registers,id', 'options' => fn () => CashRegister::pluck('serial', 'id')->all(), 'empty' => '— toate casele —'],
                    'plu' => ['PLU', 'text', 'required|max:40'],
                    'item_id' => ['Produs', 'select', 'required|exists:items,id', 'options' => $items],
                    'base_quantity_per_unit' => ['Cantitate scăzută din stoc la o unitate vândută', 'decimal', 'required|numeric|gt:0', 'hint' => 'În unitatea de bază a produsului, ex. 0,1 kg pentru o porție de 100 g.'],
                    'display_name' => ['Nume pe tabletă', 'text', 'nullable|max:60', 'hint' => 'Câmpurile de mai jos descriu butonul de pe tableta casei. Gol = numele produsului din gestiune.'],
                    'price' => ['Preț de vânzare (lei, cu TVA)', 'decimal', 'nullable|numeric|min:0|max:999999', 'hint' => 'Fără preț și grupă de TVA, PLU-ul nu apare pe tabletă.'],
                    'vat_group' => ['Grupa de TVA din aparatul fiscal', 'select', 'nullable|in:'.implode(',', DeviceService::VAT_GROUPS), 'options' => array_combine(DeviceService::VAT_GROUPS, DeviceService::VAT_GROUPS), 'empty' => '— nesetată —', 'hint' => 'Litera grupei, exact cum este programată în casa de marcat (o confirmă tehnicianul de service).'],
                    'category' => ['Categorie pe tabletă', 'text', 'nullable|max:60', 'hint' => 'ex. Înghețată, Băuturi, Cafea.'],
                    'color' => ['Culoarea butonului', 'text', 'nullable|regex:/^#[0-9a-fA-F]{6}$/', 'hint' => 'Format #RRGGBB, ex. #F0A437. Gol = culoarea implicită.'],
                    'sort' => ['Ordine pe tabletă', 'number', 'required|integer|min:0'],
                    'active' => ['Se vinde de pe tabletă', 'checkbox', 'boolean'],
                ],
            ],
            'redirectionari' => [
                'model' => Redirect::class, 'title' => 'Redirecționări', 'singular' => 'redirecționare', 'permission' => 'continut', 'order' => 'from_path', 'public' => true,
                'columns' => ['from_path' => 'De la', 'to_path' => 'Către', 'code' => 'Cod', 'hits' => 'Accesări'],
                'fields' => [
                    'from_path' => ['De la (cale)', 'text', 'required|starts_with:/|max:700'], 'to_path' => ['Către', 'text', 'required|max:700'],
                    'code' => ['Cod', 'select', 'required|in:301,302', 'options' => [301 => '301 permanent', 302 => '302 temporar']],
                ],
                'search' => ['from_path', 'to_path'],
                'check' => [self::class, 'checkRedirect'],
            ],
            'teme' => [
                'model' => SeasonalTheme::class, 'title' => 'Teme sezoniere', 'singular' => 'temă', 'permission' => 'continut', 'order' => 'starts_on', 'public' => true,
                'links' => [['admin.themes.preview', 'Previzualizare']],
                'columns' => ['name' => 'Nume', 'starts_on' => 'De la', 'ends_on' => 'Până la', 'approved' => 'Validată'],
                'fields' => [
                    'code' => ['Cod', 'text', 'required|alpha_dash|max:40'], 'name' => ['Nume', 'text', 'required|max:255'],
                    'starts_on' => ['De la', 'date', 'required|date'], 'ends_on' => ['Până la', 'date', 'required|date|after_or_equal:starts_on', 'hint' => 'După această dată site-ul revine automat la tema de bază.'],
                    'approved' => ['Validată pentru publicare', 'checkbox', 'boolean', 'hint' => 'Tema apare public doar dacă este validată și în interval.'],
                    'settings.accent' => ['Culoare de accent', 'color', 'nullable|regex:/^#[0-9a-fA-F]{6}$/'],
                    'settings.message' => ['Mesaj sezonier', 'text', 'nullable|max:200'],
                ],
            ],
            'clienti' => [
                'model' => Customer::class, 'title' => 'Clienți', 'singular' => 'client', 'permission' => 'clienti', 'order' => 'name', 'no_delete' => true,
                'columns' => ['name' => 'Nume', 'email' => 'E-mail', 'phone' => 'Telefon', 'marketing_consent' => 'Acord marketing'],
                'fields' => [
                    'name' => ['Nume', 'text', 'required|max:255'], 'email' => ['E-mail', 'email', 'nullable|email'], 'phone' => ['Telefon', 'text', 'nullable|max:40'],
                    'notes' => ['Notițe', 'textarea', 'nullable'],
                ],
                'search' => ['name', 'email', 'phone'],
            ],
        ];
    }
}
