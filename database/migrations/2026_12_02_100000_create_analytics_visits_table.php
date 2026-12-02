<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per visit (see Helori\LaravelAnalytics\Tracker).
 * No IP stored: a visitor is a hash that changes every day.
 */
return new class extends Migration
{
    // Columns this migration creates
    const COLUMNS = [
        'id', 'token', 'visitor_id', 'started_at', 'last_seen_at', 'confirmed_at', 'pageviews',
        'entry_path', 'referrer_host', 'source', 'campaign', 'device_type', 'os_name', 'client_name',
    ];

    public function getConnection(): ?string
    {
        return config('analytics.connection');
    }

    public function up(): void
    {
        $table = config('analytics.table');

        // An app that had its own table with these columns keeps it, and its data (and its other
        // columns). Later migrations only add columns to the configured table, when missing.
        if(Schema::connection($this->getConnection())->hasTable($table)){
            return;
        }

        Schema::create($table, function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->string('visitor_id', 64)->index();
            $table->timestamp('started_at')->index();
            $table->timestamp('last_seen_at');
            // The browser ran the page's JavaScript: only these visits are counted
            $table->timestamp('confirmed_at')->nullable()->index();
            $table->unsignedInteger('pageviews')->default(0);
            $table->string('entry_path', 255)->nullable();
            $table->string('referrer_host', 255)->nullable()->index();
            $table->string('source', 100)->nullable()->index();
            $table->string('campaign', 100)->nullable();
            $table->string('device_type', 30)->nullable();
            $table->string('os_name', 50)->nullable();
            $table->string('client_name', 50)->nullable();
        });
    }

    /**
     * Drops the table only when it is the one this migration created: an app's own table,
     * kept by up(), has more columns, and is left with its data.
     */
    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $table = config('analytics.table');

        if(!$schema->hasTable($table)){
            return;
        }
        if(array_diff($schema->getColumnListing($table), self::COLUMNS)){
            return;
        }

        $schema->drop($table);
    }
};
