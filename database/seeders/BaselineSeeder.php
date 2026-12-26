<?php

namespace Database\Seeders;

use App\Domain\Content\Models\Flavor;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Locations\Models\Location;
use Illuminate\Database\Seeder;

/**
 * Inventarul de pornire din specificație, importat ca CIORNĂ / NEVERIFICAT.
 * Nimic nu apare public până la validare: nu se deduc adrese, programe, compoziții, alergeni sau disponibilitate.
 */
class BaselineSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleSeeder::class);
        foreach ([['kg', 'kilogram', 'masa'], ['g', 'gram', 'masa'], ['l', 'litru', 'volum'], ['ml', 'mililitru', 'volum'], ['buc', 'bucată', 'bucati']] as [$c, $n, $d]) {
            Unit::firstOrCreate(['code' => $c], ['name' => $n, 'dimension' => $d]);
        }
        $note = 'Reper preluat din site-ul vechi. Programul general observat acolo (09:00–22:00) este informație istorică, neconfirmată pentru acest punct.';
        foreach ([['piata-teatrului', 'Piața Teatrului', 'Piața Teatrului nr. 10'], ['zoo', 'Zoo', null], ['complexul-weekend', 'Complexul Weekend', null],
            ['cetatea-medievala', 'Cetatea Medievală', null], ['platoul-cornesti', 'Platoul Cornești', null]] as $i => [$slug, $name, $address]) {
            Location::firstOrCreate(['slug' => $slug], ['name' => $name, 'address' => $address, 'historical_note' => $note, 'sort' => $i,
                'public_status' => 'ciorna', 'commercial_status' => 'neverificat', 'schedule_confirmed' => false]);
        }
        foreach ([['capsuni', 'Căpșuni', '#e58a98', '#b83a55', 'neted', null], ['alune', 'Alune', '#c9a57a', '#7a5230', 'bucati', 'alune'], ['caramel-sarat', 'Caramel sărat', '#d9a35c', '#9a5a12', 'striat', null],
            ['fistic', 'Fistic', '#a9b46a', '#5c6b2a', 'neted', 'fistic'], ['nuca', 'Nucă', '#c8ad8a', '#6f4e2f', 'bucati', null], ['ciocolata-cu-alune', 'Ciocolată cu alune', '#6b422b', '#3a2114', 'bucati', 'alune'],
            ['midnight-cookie-gelato', 'Midnight Cookie Gelato', '#4a4046', '#1f191d', 'bucati', 'ciocolata'], ['cookie-gelato', 'Cookie Gelato', '#e3cfa8', '#5a3b22', 'bucati', 'ciocolata'],
            ['catina', 'Cătină', '#f0a437', '#b56a00', 'neted', null], ['afine', 'Afine', '#7a5a9a', '#3f2a5c', 'striat', 'fructe']] as $i => [$slug, $name, $color, $accent, $texture, $topping]) {
            // Culorile, textura și toppingul sunt doar parametri vizuali pentru scena 3D; se ajustează după fotografiile reale.
            Flavor::firstOrCreate(['slug' => $slug], ['name' => $name, 'color' => $color, 'accent' => $accent, 'texture' => $texture, 'topping' => $topping, 'sort' => $i,
                'status' => 'ciorna', 'production_page_path' => '/cum-producem']);
        }
    }
}
