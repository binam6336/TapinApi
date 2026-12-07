<?php

use App\Services\ConnectionSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        app(ConnectionSchema::class)->ensure(DB::connection($this->getConnection()));
    }

    public function down(): void
    {
        // Tables can contain profiles encrypted by a pre-Laravel deployment.
        // Leave those tables and all connection data intact on rollback.
    }
};
