<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('active')->default(true);
            $t->text('two_factor_secret')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->unsignedBigInteger('two_factor_last_step')->nullable();
        });

        Schema::create('locations', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('name');
            $t->string('address')->nullable();
            $t->string('city')->default('Târgu Mureș');
            $t->text('landmarks')->nullable();
            $t->text('access_notes')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->boolean('coordinates_verified')->default(false);
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('maps_url', 500)->nullable();
            $t->string('review_url', 500)->nullable();
            // Trei axe independente: vizibilitate pe site, activitate comercială, sezon.
            $t->string('public_status', 20)->default('ciorna');        // ciorna | publicat
            $t->string('commercial_status', 20)->default('neverificat'); // neverificat | activ | inactiv
            $t->boolean('schedule_confirmed')->default(false);
            $t->date('season_start')->nullable();
            $t->date('season_end')->nullable();
            $t->text('historical_note')->nullable();
            $t->string('source_ref')->nullable()->index();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('location_hours', function (Blueprint $t) {
            $t->id();
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('weekday'); // 1 = luni ... 7 = duminică (ISO)
            $t->boolean('closed')->default(false);
            $t->time('opens')->nullable();
            $t->time('closes')->nullable();
            $t->unique(['location_id', 'weekday']);
        });

        Schema::create('location_exceptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->boolean('closed')->default(true);
            $t->time('opens')->nullable();
            $t->time('closes')->nullable();
            $t->string('note')->nullable();
            $t->unique(['location_id', 'date']);
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->boolean('requires_2fa')->default(false);
            $t->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            $t->string('permission', 80); // resursă.acțiune, ex. stoc.confirma
            $t->unique(['role_id', 'permission']);
        });

        Schema::create('role_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            // NULL = toate locațiile; altfel rolul e valabil doar pentru locația indicată.
            $t->foreignId('location_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unique(['user_id', 'role_id', 'location_id']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 60);
            $t->string('subject_type', 120)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->json('changes')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'role_user', 'role_permissions', 'roles', 'location_exceptions', 'location_hours', 'locations'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['active', 'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes', 'two_factor_last_step']));
    }
};
