<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->string('path');                 // relativ la discul public „media”
            $t->string('original_name')->nullable();
            $t->string('mime', 80);
            $t->unsignedBigInteger('bytes');
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->char('sha256', 64)->unique();
            $t->string('alt', 500)->nullable();
            $t->string('caption', 500)->nullable();
            $t->string('credit')->nullable();
            $t->decimal('focal_x', 5, 4)->default(0.5);
            $t->decimal('focal_y', 5, 4)->default(0.5);
            $t->json('variants')->nullable();   // [{w, path, format}]
            $t->string('source_url', 1000)->nullable();
            $t->string('source_ref')->nullable()->index();
            $t->boolean('needs_review')->default(false);
            $t->timestamps();
        });

        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->string('path')->unique();       // ex. „/”, „/despre-noi”
            $t->string('template', 40)->default('standard');
            $t->string('title');
            $t->unsignedBigInteger('published_version_id')->nullable();
            $t->string('source_ref')->nullable()->index();
            $t->boolean('locally_edited')->default(false); // importul nu suprascrie editările locale
            $t->timestamps();
        });

        // Fiecare salvare = versiune nouă cu instantaneu complet (titlu, SEO, secțiuni ordonate).
        Schema::create('page_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('page_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->string('status', 20)->default('ciorna'); // ciorna | programat | publicat | arhivat
            $t->timestamp('publish_at')->nullable();
            $t->json('content');
            $t->string('origin', 20)->default('editor'); // editor | import
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['page_id', 'version']);
            $t->index(['status', 'publish_at']);
        });

        Schema::create('galleries', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('title');
            $t->unsignedInteger('sort')->default(0);
            $t->string('source_ref')->nullable();
            $t->timestamps();
        });

        Schema::create('gallery_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('gallery_id')->constrained()->cascadeOnDelete();
            $t->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $t->unsignedInteger('sort')->default(0);
            $t->string('caption', 500)->nullable();
        });

        Schema::create('location_media', function (Blueprint $t) {
            $t->id();
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::create('flavors', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('status', 20)->default('ciorna'); // ciorna | publicat
            $t->json('labels')->nullable();
            $t->json('allergens')->nullable();
            $t->boolean('allergens_verified')->default(false); // alergenii apar public doar dacă sunt verificați
            $t->string('color', 9)->default('#f3e6c8');
            $t->string('accent', 9)->default('#7a4a2b');
            $t->string('texture', 12)->default('neted'); // neted | bucati | striat
            $t->string('topping', 12)->nullable();
            $t->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete(); // legătura internă cu ERP; nu se expune public
            $t->string('production_page_path')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->string('source_ref')->nullable();
            $t->timestamps();
        });

        // Disponibilitate publicată manual, pe zi și punct.
        Schema::create('availability_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->json('flavor_ids');
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['location_id', 'date']);
        });

        Schema::create('redirects', function (Blueprint $t) {
            $t->id();
            $t->string('from_path', 700)->unique();
            $t->string('to_path', 700);
            $t->unsignedSmallInteger('code')->default(301);
            $t->unsignedBigInteger('hits')->default(0);
            $t->string('source', 20)->default('manual');
            $t->timestamps();
        });

        Schema::create('seasonal_themes', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->boolean('approved')->default(false);
            $t->json('settings')->nullable(); // culori, mesaj, imagine validată
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 80)->primary();
            $t->json('value')->nullable();
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable()->index();
            $t->string('phone', 40)->nullable();
            $t->text('notes')->nullable();
            $t->boolean('marketing_consent')->default(false);
            $t->timestamp('marketing_consent_at')->nullable();
            $t->timestamp('anonymized_at')->nullable();
            $t->timestamps();
        });

        Schema::create('inquiries', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 20)->unique();
            $t->string('type', 20); // contact | eveniment
            $t->uuid('idempotency_key')->unique();
            $t->string('status', 20)->default('nou'); // nou | contactat | ofertat | confirmat | finalizat | pierdut
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('email');
            $t->string('phone', 40)->nullable();
            $t->text('message')->nullable();
            $t->string('event_type', 80)->nullable();
            $t->date('event_date')->nullable();
            $t->string('event_city', 120)->nullable();
            $t->unsignedInteger('guests')->nullable();
            $t->text('preferences')->nullable();
            $t->boolean('marketing_consent')->default(false);
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_on')->nullable();
            $t->string('lost_reason')->nullable();
            $t->string('notification_status', 20)->default('in_asteptare'); // in_asteptare | trimis | esuat
            $t->unsignedSmallInteger('notification_attempts')->default(0);
            $t->timestamp('notification_next_at')->nullable();
            $t->string('notification_error', 500)->nullable();
            $t->timestamp('anonymized_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['notification_status', 'notification_next_at']);
        });

        Schema::create('inquiry_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 20); // nota | apel | email | stare | oferta | sistem
            $t->text('body')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $t->string('number', 40)->unique();
            $t->json('lines'); // [{descriere, cantitate, pret_unitar}]
            $t->decimal('total', 18, 2);
            $t->date('valid_until')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['offers', 'inquiry_activities', 'inquiries', 'customers', 'settings', 'seasonal_themes', 'redirects', 'availability_days', 'flavors', 'location_media', 'gallery_items', 'galleries', 'page_versions', 'pages', 'media'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
