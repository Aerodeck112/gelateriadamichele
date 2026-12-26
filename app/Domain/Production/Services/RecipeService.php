<?php

namespace App\Domain\Production\Services;

use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Inventory\Services\StockException;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Production\Models\Recipe;
use App\Domain\Production\Models\RecipeVersion;
use App\Support\Dec;
use Illuminate\Support\Facades\DB;

class RecipeService
{
    public function __construct(private StockService $stock)
    {
    }

    /** Versiune nouă (ciornă), copiată din ultima. Versiunile folosite în producție nu se modifică. */
    public function newVersion(Recipe $recipe, ?int $userId = null): RecipeVersion
    {
        return DB::transaction(function () use ($recipe, $userId) {
            $last = $recipe->versions()->orderByDesc('version')->lockForUpdate()->first();
            $v = $recipe->versions()->create([
                'version' => ($last?->version ?? 0) + 1, 'status' => 'ciorna',
                'yield_quantity' => $last?->yield_quantity ?? 1, 'expected_loss' => $last?->expected_loss ?? 0,
                'portion_quantity' => $last?->portion_quantity, 'steps' => $last?->steps, 'allergens' => $last?->allergens,
                'created_by' => $userId,
            ]);
            foreach ($last?->ingredients ?? [] as $i) {
                $v->ingredients()->create($i->only(['item_id', 'unit_id', 'quantity', 'sub_recipe_id', 'sort']));
            }

            return $v;
        });
    }

    public function activate(RecipeVersion $version): void
    {
        $this->assertNoCycle($version);
        DB::transaction(function () use ($version) {
            RecipeVersion::where('recipe_id', $version->recipe_id)->where('status', 'activa')->update(['status' => 'arhivata']);
            $version->update(['status' => 'activa']);
        });
    }

    /** Subrețetele nu pot forma cicluri. */
    public function assertNoCycle(RecipeVersion $version): void
    {
        $visit = function (int $recipeId, array $path) use (&$visit) {
            if (in_array($recipeId, $path, true)) {
                throw new StockException('Rețeta conține un ciclu de subrețete.');
            }
            $active = RecipeVersion::where('recipe_id', $recipeId)->where('status', 'activa')->with('ingredients')->first();
            foreach ($active?->ingredients ?? [] as $i) {
                if ($i->sub_recipe_id) {
                    $visit($i->sub_recipe_id, [...$path, $recipeId]);
                }
            }
        };
        foreach ($version->ingredients as $i) {
            if ($i->sub_recipe_id) {
                $visit($i->sub_recipe_id, [$version->recipe_id]);
            }
        }
    }

    /**
     * Recalculare la cantitatea dorită, cu cost estimat din stocul curent (media ponderată a loturilor disponibile).
     * Costul este o ESTIMARE; costul real se fixează pe fișa de producție, din loturile consumate.
     */
    public function scale(RecipeVersion $version, string $desiredQuantity): array
    {
        $factor = Dec::div($desiredQuantity, $version->yield_quantity);
        $lines = [];
        $total = Dec::of(0);
        $complete = true;
        foreach ($version->ingredients()->with('item', 'unit')->orderBy('sort')->get() as $i) {
            $qty = Dec::mul($i->quantity, $factor);
            $base = $this->stock->toBase($i->item, $i->unit_id, $qty);
            $avg = $this->averageCost($i->item_id);
            $complete = $complete && $avg !== null;
            $cost = $avg === null ? null : Dec::money(Dec::of($base)->multipliedBy(Dec::of($avg)));
            $total = $total->plus(Dec::of($cost ?? 0));
            $lines[] = ['articol' => $i->item->name, 'cantitate' => $qty, 'unitate' => $i->unit->code, 'cantitate_baza' => $base, 'cost_estimat' => $cost];
        }
        $portions = $version->portion_quantity ? Dec::div($desiredQuantity, $version->portion_quantity) : null;

        return [
            'cantitate' => Dec::qty($desiredQuantity), 'factor' => $factor, 'linii' => $lines,
            'cost_complet' => $complete,
            'cost_sarja' => $complete ? Dec::money($total) : null,
            'cost_unitar' => $complete ? Dec::div($total, $desiredQuantity) : null,
            'cost_portie' => $complete && $portions ? Dec::money(Dec::of($total)->dividedBy(Dec::of($portions), 6, \Brick\Math\RoundingMode::HalfUp)) : null,
        ];
    }

    private function averageCost(int $itemId): ?string
    {
        $row = StockBalance::join('lots', 'lots.id', '=', 'stock_balances.lot_id')->where('stock_balances.item_id', $itemId)
            ->where('stock_balances.quantity', '>', 0)
            ->selectRaw('SUM(stock_balances.quantity) q, SUM(stock_balances.quantity * lots.unit_cost) v')->first();

        return $row && $row->q > 0 ? Dec::div($row->v, $row->q) : null;
    }
}
