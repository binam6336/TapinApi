<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('assistant_knowledge');
        $schema->dropIfExists('assistant_preferences');
    }

    public function down(): void
    {
        // Removing the retired feature and its data is irreversible.
    }
};
