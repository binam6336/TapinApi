<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $this->ensure('profiles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('service', 16);
            $table->string('name', 80);
            $table->mediumText('data');
            $table->unique(['service', 'name']);
        });
        $this->ensure('request_drafts', function (Blueprint $table): void {
            $table->string('service', 16);
            $table->string('endpoint', 64);
            $table->mediumText('data');
            $table->primary(['service', 'endpoint']);
        });
        $this->ensure('connection_request_drafts', function (Blueprint $table): void {
            $table->unsignedInteger('profile_id');
            $table->string('endpoint', 64);
            $table->mediumText('data');
            $table->primary(['profile_id', 'endpoint']);
            $table->foreign('profile_id')->references('id')->on('profiles')->cascadeOnDelete();
        });
        $this->ensure('profile_order', function (Blueprint $table): void {
            $table->string('service', 16)->primary();
            $table->longText('profile_ids');
        });
    }

    private function ensure(string $name, Closure $columns): void
    {
        if (Schema::hasTable($name)) return;
        Schema::create($name, function (Blueprint $table) use ($columns): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_bin';
            $columns($table);
        });
    }

    public function down(): void
    {
        // Tables can contain profiles encrypted by a pre-Laravel deployment.
        // Leave those tables and all connection data intact on rollback.
    }
};
