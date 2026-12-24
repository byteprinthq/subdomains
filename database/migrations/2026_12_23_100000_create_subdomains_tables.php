<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subdomains_domains', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 191)->unique();
            $table->string('provider', 30);
            // Encrypted with the key of the panel.
            $table->text('keys');
            $table->json('zone');
            $table->json('rules');
            // What stands in the way for the whole domain, and what the provider said.
            $table->string('problem', 30)->nullable();
            $table->string('said', 300)->nullable();
            $table->boolean('going')->default(false);
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('subdomains_names', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('domain_id')->constrained('subdomains_domains')->cascadeOnDelete();
            // As DNS writes it. Two people cannot have the same one: this index decides.
            $table->string('label', 63);
            $table->unsignedInteger('server_id')->nullable();
            // Known after the server is gone.
            $table->string('server_name', 191);
            // Empty: the main address of the server, whichever that is.
            $table->unsignedInteger('allocation_id')->nullable();
            $table->unsignedInteger('user_id')->nullable();
            // new, ready, off, waiting, problem, going
            $table->string('state', 10)->default('new');
            $table->string('problem', 30)->nullable();
            $table->string('said', 300)->nullable();
            // What was wanted when everything was right the last time.
            $table->string('done', 40)->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamp('due_at')->nullable();
            $table->timestamps();
            $table->unique(['domain_id', 'label']);
            $table->index('due_at');
            $table->foreign('server_id')->references('id')->on('servers')->nullOnDelete();
            $table->foreign('allocation_id')->references('id')->on('allocations')->nullOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        // Every record we made, and nothing else. What is not in here is never touched.
        Schema::create('subdomains_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('name_id')->constrained('subdomains_names')->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('host');
            $table->string('content', 300);
            $table->unsignedInteger('ttl');
            // What the provider calls it. Empty while nobody knows whether it was made.
            $table->string('remote', 600)->nullable();
            // A note drawn by chance that goes with the record where the provider keeps notes. It proves that a record is ours.
            $table->string('mark', 90)->nullable();
            // What it is being changed to, until the provider has said that it is done.
            $table->string('next', 300)->nullable();
            $table->timestamps();
        });
        // Records of tests that may still be at a provider.
        Schema::create('subdomains_trials', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30);
            // Encrypted with the key of the panel, and gone with the record.
            $table->text('keys');
            $table->json('zone');
            $table->string('domain', 191);
            $table->string('host');
            $table->string('problem', 30)->nullable();
            $table->string('said', 300)->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamp('due_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subdomains_trials');
        Schema::dropIfExists('subdomains_records');
        Schema::dropIfExists('subdomains_names');
        Schema::dropIfExists('subdomains_domains');
    }
};
