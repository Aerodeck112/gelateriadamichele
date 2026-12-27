<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Etapa 9 — tablete Android: dispozitive, coduri de activare, vânzări raportate de tabletă, catalogul de pe tabletă. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_register_id')->constrained();
            $t->string('name', 80);
            $t->string('model', 120)->nullable();
            $t->string('app_version', 40)->nullable();
            $t->char('token_hash', 64)->unique(); // SHA-256 al tokenului; tokenul nu se păstrează în clar
            $t->timestamp('activated_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->json('last_status')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('device_activation_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_register_id')->constrained()->cascadeOnDelete();
            $t->char('code_hash', 64)->index(); // HMAC-SHA-256 cu cheia aplicației; codul nu se păstrează în clar
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // Un bon raportat de tabletă (deja emis de aparatul fiscal). Cheia de idempotență este uuid.
        Schema::create('device_sales', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('cash_register_id')->constrained();
            $t->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $t->string('receipt_no', 40);
            $t->dateTime('issued_at');
            $t->date('fiscal_date');
            $t->decimal('total', 18, 2);
            $t->decimal('cash', 18, 2)->default(0);
            $t->decimal('card', 18, 2)->default(0);
            $t->string('status', 20)->default('inregistrata'); // inregistrata | de_verificat
            $t->json('warnings')->nullable();
            $t->char('payload_hash', 64);
            $t->timestamps();
            $t->index(['cash_register_id', 'fiscal_date']);
            $t->index(['status', 'cash_register_id']);
        });

        Schema::table('sales_lines', function (Blueprint $t) {
            $t->foreignId('sales_import_id')->nullable()->change();
            $t->foreignId('device_sale_id')->nullable()->after('sales_import_id')->constrained();
            $t->foreignId('stock_document_id')->nullable()->constrained(); // doar liniile venite de la tabletă
            $t->boolean('stock_pending')->default(false); // linie de la tabletă al cărei stoc nu a fost încă descărcat
        });

        Schema::table('plu_mappings', function (Blueprint $t) {
            $t->string('display_name', 60)->nullable();
            $t->decimal('price', 18, 2)->nullable();
            $t->char('vat_group', 1)->nullable(); // grupa de TVA programată în aparatul fiscal
            $t->string('category', 60)->nullable();
            $t->string('color', 7)->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('active')->default(true);
        });

        Schema::table('z_reports', function (Blueprint $t) {
            $t->json('vat_breakdown')->nullable();
            $t->unsignedInteger('receipts_count')->nullable();
            $t->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
        });

        // Instalările existente: rolurile deja create primesc noile permisiuni (seederul nu suprascrie roluri existente).
        foreach (['manager' => ['dispozitive.vede', 'dispozitive.administreaza'], 'operator_locatie' => ['dispozitive.vede']] as $code => $perms) {
            if ($roleId = DB::table('roles')->where('code', $code)->value('id')) {
                foreach ($perms as $p) {
                    DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission' => $p]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'like', 'dispozitive.%')->delete();
        Schema::table('z_reports', function (Blueprint $t) {
            $t->dropConstrainedForeignId('device_id');
            $t->dropColumn(['vat_breakdown', 'receipts_count']);
        });
        Schema::table('plu_mappings', fn (Blueprint $t) => $t->dropColumn(['display_name', 'price', 'vat_group', 'category', 'color', 'sort', 'active']));
        DB::table('sales_lines')->whereNotNull('device_sale_id')->delete();
        Schema::table('sales_lines', function (Blueprint $t) {
            $t->dropConstrainedForeignId('device_sale_id');
            $t->dropConstrainedForeignId('stock_document_id');
            $t->dropColumn('stock_pending');
        });
        foreach (['device_sales', 'device_activation_codes', 'devices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
