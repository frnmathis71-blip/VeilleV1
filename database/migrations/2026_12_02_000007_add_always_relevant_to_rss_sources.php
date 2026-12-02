<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rss_sources', function (Blueprint $table) {
            // Every article of such a source (CERT-FR alerts…) is kept whatever its score.
            $table->boolean('always_relevant')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('rss_sources', fn (Blueprint $table) => $table->dropColumn('always_relevant'));
    }
};
