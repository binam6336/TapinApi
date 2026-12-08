<?php

use App\Services\Assistant\KnowledgeStore;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        KnowledgeStore::ensure(DB::connection($this->getConnection()));
    }

    public function down(): void
    {
        // A deployment rollback must preserve user-curated knowledge.
    }
};
