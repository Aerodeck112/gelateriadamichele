<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Services\StockException;
use App\Domain\Production\Models\Recipe;
use App\Domain\Production\Models\RecipeVersion;
use App\Domain\Production\Services\RecipeService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class RecipeController extends Controller
{
    public function __construct(private RecipeService $recipes)
    {
    }

    public function index()
    {
        return view('admin.recipes.index', [
            'recipes' => Recipe::with('item', 'versions')->orderBy('name')->get(),
            'items' => Item::whereIn('type', ['semifabricat', 'produs_finit'])->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|max:255', 'item_id' => 'required|exists:items,id']);
        $recipe = Recipe::create($data);
        $this->recipes->newVersion($recipe, $request->user()->id);
        Audit::log('reteta.creata', $recipe, $data);

        return redirect()->route('admin.recipes.show', $recipe);
    }

    public function show(Request $request, Recipe $recipe)
    {
        $version = $request->query('v')
            ? $recipe->versions()->where('version', $request->query('v'))->firstOrFail()
            : ($recipe->versions()->orderByRaw("status = 'ciorna' DESC, version DESC")->first());
        $version->load('ingredients.item', 'ingredients.unit');
        $scaled = null;
        $error = null;
        try {
            $scaled = $this->recipes->scale($version, str_replace(',', '.', (string) $request->query('cantitate', $version->yield_quantity)));
        } catch (StockException|\Throwable $e) {
            $error = $e instanceof StockException ? $e->getMessage() : 'Cantitate invalidă.';
        }

        return view('admin.recipes.show', [
            'recipe' => $recipe->load('item.baseUnit', 'versions'), 'version' => $version, 'scaled' => $scaled, 'scaleError' => $error,
            'items' => Item::where('active', true)->whereIn('type', ['materie_prima', 'semifabricat', 'ambalaj'])->orderBy('name')->get(),
            'units' => Unit::orderBy('code')->get(), 'subrecipes' => Recipe::where('id', '<>', $recipe->id)->get()->keyBy('item_id'),
        ]);
    }

    public function update(Request $request, RecipeVersion $version)
    {
        $this->draftOnly($version);
        $data = $request->validate([
            'yield_quantity' => 'required|numeric|gt:0', 'expected_loss' => 'nullable|numeric|min:0', 'portion_quantity' => 'nullable|numeric|gt:0',
            'steps' => 'nullable|string', 'allergens' => 'nullable|string',
        ]);
        $data['allergens'] = array_values(array_filter(array_map('trim', explode(',', (string) ($data['allergens'] ?? '')))));
        $data['expected_loss'] ??= 0;
        $version->update($data);
        Audit::log('reteta.versiune.modificata', $version, $data);

        return back()->with('status', 'Versiune salvată.');
    }

    public function addIngredient(Request $request, RecipeVersion $version)
    {
        $this->draftOnly($version);
        $data = $request->validate(['item_id' => 'required|exists:items,id', 'unit_id' => 'required|exists:units,id', 'quantity' => 'required|numeric|gt:0']);
        $sub = Recipe::where('item_id', $data['item_id'])->where('id', '<>', $version->recipe_id)->value('id');
        $ing = $version->ingredients()->create($data + ['sub_recipe_id' => $sub, 'sort' => $version->ingredients()->count()]);
        try {
            $this->recipes->assertNoCycle($version->load('ingredients'));
            app(\App\Domain\Inventory\Services\StockService::class)->toBase($ing->item, (int) $ing->unit_id, '1');
        } catch (StockException $e) {
            $ing->delete();

            return back()->withErrors(['_' => $e->getMessage()]);
        }

        return back()->with('status', 'Ingredient adăugat.');
    }

    public function removeIngredient(RecipeVersion $version, int $ingredient)
    {
        $this->draftOnly($version);
        $version->ingredients()->whereKey($ingredient)->delete();

        return back();
    }

    public function newVersion(Request $request, Recipe $recipe)
    {
        $v = $this->recipes->newVersion($recipe, $request->user()->id);
        Audit::log('reteta.versiune.noua', $v, ['version' => $v->version]);

        return redirect()->route('admin.recipes.show', [$recipe, 'v' => $v->version]);
    }

    public function activate(RecipeVersion $version)
    {
        abort_if($version->ingredients()->count() === 0, 422, 'Versiunea nu are ingrediente.');
        try {
            $this->recipes->activate($version);
        } catch (StockException $e) {
            return back()->withErrors(['_' => $e->getMessage()]);
        }
        Audit::log('reteta.versiune.activata', $version, ['version' => $version->version]);

        return back()->with('status', 'Versiunea este acum cea activă.');
    }

    private function draftOnly(RecipeVersion $version): void
    {
        abort_unless($version->status === 'ciorna', 422, 'Versiunile activate nu se mai modifică. Creați o versiune nouă.');
    }
}
