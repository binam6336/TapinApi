<?php

use App\Services\DashboardUsers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DashboardUsers::ensure(DB::connection($this->getConnection()));
    }

    public function down(): void
    {
        // Preserve dashboard accounts when rolling back a deployment.
    }
};
