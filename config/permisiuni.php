<?php

/**
 * Catalogul permisiunilor: resursă.acțiune. Rolurile inițiale sunt configurabile din /admin/roluri.
 * Wildcard: „*” (tot), „resursa.*”, „*.actiune”.
 */
return [
    'resurse' => [
        'panou' => 'Panou', 'utilizatori' => 'Utilizatori și roluri', 'audit' => 'Istoric modificări', 'setari' => 'Setări',
        'continut' => 'Conținut site', 'media' => 'Media', 'locatii' => 'Locații', 'arome' => 'Arome', 'disponibilitate' => 'Disponibilitate zilnică',
        'cereri' => 'Cereri CRM', 'clienti' => 'Clienți', 'nomenclator' => 'Nomenclatoare gestiune', 'stoc' => 'Stocuri și documente',
        'productie' => 'Producție', 'retete' => 'Rețetar', 'case' => 'Case de marcat', 'dispozitive' => 'Tablete (dispozitive)', 'vanzari' => 'Vânzări și rapoarte Z', 'rapoarte' => 'Rapoarte',
    ],
    'actiuni' => [
        'vede' => 'Vede', 'editeaza' => 'Editează', 'confirma' => 'Confirmă', 'storneaza' => 'Stornează',
        'publica' => 'Publică', 'exporta' => 'Exportă', 'anonimizeaza' => 'Anonimizează', 'administreaza' => 'Administrează',
    ],
    'roluri' => [
        'administrator' => ['name' => 'Administrator', 'requires_2fa' => true, 'permissions' => ['*']],
        'manager' => ['name' => 'Manager', 'requires_2fa' => false, 'permissions' => [
            'panou.vede', 'audit.vede', 'continut.*', 'media.*', 'locatii.*', 'arome.*', 'disponibilitate.*', 'cereri.*', 'clienti.*',
            'nomenclator.*', 'stoc.*', 'productie.*', 'retete.*', 'case.*', 'dispozitive.*', 'vanzari.*', 'rapoarte.*', 'utilizatori.vede',
        ]],
        'laborator' => ['name' => 'Laborator', 'requires_2fa' => false, 'permissions' => [
            'panou.vede', 'retete.vede', 'productie.vede', 'productie.editeaza', 'productie.confirma', 'stoc.vede', 'stoc.editeaza', 'nomenclator.vede',
        ]],
        'gestionar' => ['name' => 'Gestionar', 'requires_2fa' => false, 'permissions' => [
            'panou.vede', 'nomenclator.*', 'stoc.*', 'rapoarte.vede', 'rapoarte.exporta',
        ]],
        'operator_locatie' => ['name' => 'Operator locație', 'requires_2fa' => false, 'permissions' => [
            'panou.vede', 'disponibilitate.vede', 'disponibilitate.editeaza', 'stoc.vede', 'stoc.editeaza', 'stoc.confirma',
            'case.vede', 'dispozitive.vede', 'vanzari.vede', 'vanzari.editeaza',
        ]],
        'marketing' => ['name' => 'Marketing', 'requires_2fa' => false, 'permissions' => [
            'panou.vede', 'continut.*', 'media.*', 'arome.*', 'locatii.vede', 'locatii.editeaza', 'cereri.vede', 'cereri.editeaza',
        ]],
        'contabil' => ['name' => 'Contabil (citire)', 'requires_2fa' => false, 'permissions' => ['*.vede', 'rapoarte.exporta', 'vanzari.exporta', 'stoc.exporta']],
    ],
];
