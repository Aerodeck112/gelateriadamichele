<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Resources;
use App\Domain\Access\Audit;
use App\Domain\Content\Services\PageService;
use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class CrudController extends Controller
{
    private function def(string $resource, string $action): array
    {
        $def = Resources::get($resource) ?? abort(404);
        abort_unless(request()->user()->allows($def['permission'].'.'.$action), 403);

        return $def + ['key' => $resource];
    }

    /** Restricția pe locație: utilizatorul vede și modifică doar înregistrările locațiilor sale. */
    private function scoped(array $def, string $action)
    {
        $q = $def['model']::query();
        if (isset($def['scope_field'])) {
            $ids = request()->user()->locationScope($def['permission'].'.'.$action);
            if ($ids !== null) {
                $q->whereIn($def['scope_field'], $ids);
            }
        }

        return $q;
    }

    public function index(Request $request, string $resource)
    {
        $def = $this->def($resource, 'vede');
        $q = $this->scoped($def, 'vede');
        if (($term = trim((string) $request->query('q'))) !== '' && ! empty($def['search'])) {
            $q->where(fn ($w) => collect($def['search'])->each(fn ($f) => $w->orWhere($f, 'like', '%'.addcslashes($term, '%_\\').'%')));
        }

        return view('admin.crud.index', ['def' => $def, 'rows' => $q->orderBy($def['order'])->paginate(30)->withQueryString(), 'options' => $this->options($def)]);
    }

    public function create(string $resource)
    {
        $def = $this->def($resource, 'editeaza');

        return view('admin.crud.form', ['def' => $def, 'row' => new $def['model'], 'options' => $this->options($def)]);
    }

    public function edit(string $resource, int $id)
    {
        $def = $this->def($resource, 'editeaza');

        return view('admin.crud.form', ['def' => $def, 'row' => $this->scoped($def, 'editeaza')->findOrFail($id), 'options' => $this->options($def)]);
    }

    public function store(Request $request, string $resource)
    {
        return $this->save($request, $this->def($resource, 'editeaza'), null);
    }

    public function update(Request $request, string $resource, int $id)
    {
        $def = $this->def($resource, 'editeaza');

        return $this->save($request, $def, $this->scoped($def, 'editeaza')->findOrFail($id));
    }

    private function save(Request $request, array $def, $row)
    {
        $rules = [];
        foreach ($def['fields'] as $name => $f) {
            $rules[$name] = $f[1] === 'checkbox' ? 'nullable' : $f[2];
        }
        $input = $request->validate($rules);
        $data = [];
        foreach ($def['fields'] as $name => $f) {
            $value = Arr::get($input, $name);
            $value = match ($f[1]) {
                'checkbox' => $request->boolean($name),
                'tags' => array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn ($v) => $v !== '')),
                'decimal' => $value === null ? null : str_replace(',', '.', (string) $value),
                default => $value,
            };
            Arr::set($data, $name, $value);
        }
        $row ??= new $def['model'];
        // Un utilizator restrâns pe locații nu poate muta înregistrarea pe altă locație.
        if (isset($def['scope_field']) && $def['scope_field'] !== 'id') {
            $ids = $request->user()->locationScope($def['permission'].'.editeaza');
            abort_if($ids !== null && ! in_array((int) ($data[$def['scope_field']] ?? 0), $ids, true), 403);
        } elseif (isset($def['scope_field']) && ! $row->exists) {
            abort_if($request->user()->locationScope($def['permission'].'.editeaza') !== null, 403);
        }
        if (isset($def['check']) && ($error = $def['check']($data, $row))) {
            return back()->withInput()->withErrors(['_' => $error]);
        }
        $row->fill($data);
        $changes = $row->getDirty();
        try {
            $row->save();
        } catch (QueryException $e) {
            return back()->withInput()->withErrors(['_' => $e->getCode() === '23000' ? 'Există deja o înregistrare cu aceste valori unice.' : 'Salvarea a eșuat.']);
        }
        Audit::log($def['key'].($row->wasRecentlyCreated ? '.creat' : '.modificat'), $row, $changes);
        if (! empty($def['public'])) {
            PageService::flushPublicCache();
        }

        return redirect()->route('admin.crud.index', $def['key'])->with('status', 'Salvat.');
    }

    public function destroy(Request $request, string $resource, int $id)
    {
        $def = $this->def($resource, 'editeaza');
        abort_if(! empty($def['no_delete']), 403);
        $row = $this->scoped($def, 'editeaza')->findOrFail($id);
        try {
            $row->delete();
        } catch (QueryException) {
            return back()->withErrors(['_' => 'Înregistrarea este folosită în alte documente și nu poate fi ștearsă. O puteți dezactiva.']);
        }
        Audit::log($def['key'].'.sters', $row, $row->getAttributes());
        if (! empty($def['public'])) {
            PageService::flushPublicCache();
        }

        return back()->with('status', 'Șters.');
    }

    private function options(array $def): array
    {
        $out = [];
        foreach ($def['fields'] as $name => $f) {
            if (isset($f['options'])) {
                $out[$name] = is_callable($f['options']) ? $f['options']() : $f['options'];
            }
        }

        return $out;
    }
}
