<?php

namespace App\Admin;

final class Menu
{
    /** [grup => [[etichetă, rută, parametri, permisiune]]] */
    public static function items(): array
    {
        $c = fn (string $label, string $res, string $perm) => [$label, 'admin.crud.index', [$res], $perm];

        return [
            '' => [['Panou', 'admin.dashboard', [], 'panou.vede']],
            'Site' => [
                ['Pagini', 'admin.pages.index', [], 'continut.vede'], ['Media', 'admin.media.index', [], 'media.vede'],
                ['Galerii', 'admin.galleries.index', [], 'continut.vede'],
                $c('Locații', 'locatii', 'locatii.vede'), $c('Arome', 'arome', 'arome.vede'),
                ['Ce găsești azi', 'admin.availability.index', [], 'disponibilitate.vede'],
                $c('Teme sezoniere', 'teme', 'continut.vede'), $c('Redirecționări', 'redirectionari', 'continut.vede'),
                ['Import conținut', 'admin.import.index', [], 'continut.publica'],
            ],
            'Clienți' => [['Cereri', 'admin.inquiries.index', [], 'cereri.vede'], $c('Clienți', 'clienti', 'clienti.vede')],
            'Gestiune' => [
                ['Stoc curent', 'admin.stock.index', [], 'stoc.vede'], ['Documente', 'admin.documents.index', [], 'stoc.vede'],
                ['Rețetar', 'admin.recipes.index', [], 'retete.vede'], ['Producție', 'admin.production.index', [], 'productie.vede'],
                ['Rapoarte Z', 'admin.z.index', [], 'vanzari.vede'], ['Import vânzări', 'admin.sales.index', [], 'vanzari.vede'],
                ['Rapoarte', 'admin.reports.index', [], 'rapoarte.vede'],
            ],
            'Nomenclatoare' => [
                $c('Articole', 'articole', 'nomenclator.vede'), $c('Unități', 'unitati', 'nomenclator.vede'), $c('Conversii', 'conversii', 'nomenclator.vede'),
                $c('Gestiuni', 'gestiuni', 'nomenclator.vede'), $c('Furnizori', 'furnizori', 'nomenclator.vede'),
                $c('Case de marcat', 'case', 'case.vede'), $c('Mapare PLU', 'plu', 'case.vede'),
                ['Dispozitive', 'admin.devices.index', [], 'dispozitive.vede'],
            ],
            'Administrare' => [
                ['Utilizatori', 'admin.users.index', [], 'utilizatori.vede'], ['Roluri', 'admin.roles.index', [], 'utilizatori.vede'],
                ['Istoric', 'admin.audit.index', [], 'audit.vede'], ['Setări', 'admin.settings.index', [], 'setari.vede'],
            ],
        ];
    }
}
