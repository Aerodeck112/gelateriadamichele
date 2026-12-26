<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cantități: DECIMAL(18,6) în unitatea de bază a articolului.
 * Costuri unitare: DECIMAL(18,6). Valori: DECIMAL(18,2), rotunjire HALF_UP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('code', 12)->unique();
            $t->string('name');
            $t->string('dimension', 12); // masa | volum | bucati
        });

        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('type', 20); // laborator | depozit | vanzare
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tax_id', 30)->nullable();
            $t->string('contact')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('items', function (Blueprint $t) {
            $t->id();
            $t->string('sku', 40)->unique();
            $t->string('name');
            $t->string('type', 20); // materie_prima | ambalaj | semifabricat | produs_finit
            $t->foreignId('base_unit_id')->constrained('units');
            $t->decimal('min_stock', 18, 6)->nullable();
            $t->json('allergens')->nullable();
            $t->boolean('allergens_verified')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        // Conversii explicite: 1 <unit> = <factor> unități de bază. Fără conversii implicite (ex. litri → kg).
        Schema::create('item_unit_conversions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('unit_id')->constrained();
            $t->decimal('factor', 18, 6);
            $t->string('validated_by')->nullable();
            $t->unique(['item_id', 'unit_id']);
        });

        Schema::create('lots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained();
            $t->string('code', 60);
            $t->date('expires_on')->nullable();
            $t->decimal('unit_cost', 18, 6)->default(0);
            $t->boolean('cost_estimated')->default(false);
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('production_order_id')->nullable()->index();
            $t->timestamps();
            $t->unique(['item_id', 'code']);
        });

        Schema::create('document_sequences', function (Blueprint $t) {
            $t->string('prefix', 20)->primary();
            $t->unsignedBigInteger('last')->default(0);
        });

        Schema::create('stock_documents', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20); // receptie | consum | productie | transfer | inventar | pierdere | retur | vanzare | storno
            $t->string('number', 40)->unique();
            $t->string('status', 20)->default('ciorna'); // ciorna | confirmat | stornat
            $t->string('transfer_state', 20)->nullable(); // expediat | receptionat
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('dest_warehouse_id')->nullable()->constrained('warehouses');
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->date('doc_date');
            $t->string('reason')->nullable();
            $t->string('idempotency_key', 120)->nullable()->unique();
            $t->foreignId('reverses_id')->nullable()->unique()->constrained('stock_documents');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
            $t->index(['type', 'status', 'doc_date']);
        });

        Schema::create('stock_document_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_document_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('lot_id')->nullable()->constrained();
            $t->foreignId('unit_id')->constrained();
            $t->decimal('quantity', 18, 6);       // în unitatea liniei
            $t->decimal('base_quantity', 18, 6);  // în unitatea de bază
            $t->decimal('unit_cost', 18, 6)->nullable(); // pe unitatea de bază
            $t->string('lot_code', 60)->nullable();      // pentru recepții: lotul creat
            $t->date('expires_on')->nullable();
            $t->string('note')->nullable();
        });

        // Registrul mișcărilor: sursa unică a stocului. Doar INSERT.
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_document_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('lot_id')->constrained();
            $t->decimal('quantity', 18, 6); // semn: + intrare, − ieșire
            $t->decimal('unit_cost', 18, 6);
            $t->decimal('value', 18, 2);
            $t->string('kind', 24);
            $t->timestamp('moved_at');
            $t->index(['warehouse_id', 'item_id', 'lot_id']);
            $t->index(['item_id', 'moved_at']);
            $t->index('lot_id');
        });

        // Sold derivat din registru, folosit pentru blocare la concurență. Reconstruibil: stoc:reconstruieste.
        Schema::create('stock_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('lot_id')->constrained();
            $t->decimal('quantity', 18, 6)->default(0);
            $t->unique(['warehouse_id', 'item_id', 'lot_id']);
        });

        Schema::create('recipes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained(); // produsul rezultat
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('recipe_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->string('status', 20)->default('ciorna'); // ciorna | activa | arhivata
            $t->decimal('yield_quantity', 18, 6); // randament pe șarjă, în unitatea de bază a produsului
            $t->decimal('expected_loss', 18, 6)->default(0);
            $t->decimal('portion_quantity', 18, 6)->nullable();
            $t->longText('steps')->nullable(); // intern, nu se publică
            $t->json('allergens')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['recipe_id', 'version']);
        });

        Schema::create('recipe_ingredients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recipe_version_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('unit_id')->constrained();
            $t->decimal('quantity', 18, 6);
            $t->foreignId('sub_recipe_id')->nullable()->constrained('recipes');
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::create('production_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->string('status', 20)->default('ciorna');
            $t->foreignId('recipe_version_id')->nullable()->constrained();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('production_date');
            $t->decimal('planned_quantity', 18, 6);
            $t->decimal('actual_quantity', 18, 6)->nullable();
            $t->decimal('loss_quantity', 18, 6)->nullable();
            $t->string('lot_code', 60)->nullable();
            $t->date('expires_on')->nullable();
            $t->foreignId('lot_id')->nullable()->constrained();
            $t->foreignId('stock_document_id')->nullable()->constrained();
            $t->decimal('total_cost', 18, 2)->nullable();
            $t->decimal('unit_cost', 18, 6)->nullable();
            $t->timestamps();
        });

        Schema::create('production_consumptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('production_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('lot_id')->constrained();
            $t->decimal('quantity', 18, 6); // unitate de bază
            $t->decimal('unit_cost', 18, 6)->nullable(); // înghețat la confirmare
        });

        Schema::create('cash_registers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('location_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->string('model')->nullable();
            $t->string('serial', 60)->unique();
            $t->string('fiscal_id', 60)->nullable();
            $t->string('status', 20)->default('activa');
            $t->string('mode', 20)->default('manual'); // manual | import | conectat
            $t->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('z_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_register_id')->constrained();
            $t->date('fiscal_date');
            $t->unsignedInteger('z_number');
            $t->decimal('total', 18, 2);
            $t->decimal('cash', 18, 2)->default(0);
            $t->decimal('card', 18, 2)->default(0);
            $t->decimal('other', 18, 2)->default(0);
            $t->string('source', 20)->default('manual');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['cash_register_id', 'z_number']);
            $t->index(['cash_register_id', 'fiscal_date']);
        });

        Schema::create('plu_mappings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_register_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('plu', 40);
            $t->foreignId('item_id')->constrained();
            $t->decimal('base_quantity_per_unit', 18, 6); // cât scade din stoc o unitate vândută
            $t->unique(['cash_register_id', 'plu']);
        });

        Schema::create('sales_imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_register_id')->constrained();
            $t->string('file_hash', 64);
            $t->string('filename')->nullable();
            $t->string('status', 20)->default('previzualizare'); // previzualizare | confirmat
            $t->unsignedInteger('lines_total')->default(0);
            $t->unsignedInteger('lines_new')->default(0);
            $t->unsignedInteger('lines_duplicate')->default(0);
            $t->foreignId('stock_document_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('sales_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_import_id')->constrained();
            $t->foreignId('cash_register_id')->constrained();
            $t->date('fiscal_date');
            $t->string('receipt_no', 40);
            $t->unsignedInteger('line_no');
            $t->string('plu', 40);
            $t->decimal('quantity', 18, 6);
            $t->decimal('amount', 18, 2);
            $t->foreignId('item_id')->nullable()->constrained();
            $t->unique(['cash_register_id', 'fiscal_date', 'receipt_no', 'line_no'], 'sales_lines_natural_key');
        });
    }

    public function down(): void
    {
        foreach (['sales_lines', 'sales_imports', 'plu_mappings', 'z_reports', 'cash_registers', 'production_consumptions', 'production_orders', 'recipe_ingredients', 'recipe_versions', 'recipes', 'stock_balances', 'stock_movements', 'stock_document_lines', 'stock_documents', 'lots', 'item_unit_conversions', 'items', 'suppliers', 'warehouses', 'units', 'document_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
