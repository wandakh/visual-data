<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Composite indexes untuk mempercepat query multi-cabang (ORG_CODE + soft delete)
 * dan filter tanggal/customer pada tabel `databases` berskala 200.000+ baris.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('databases', function (Blueprint $table) {
            $table->index(['ORG_CODE', 'deleted_at', 'Tanggal'], 'databases_org_deleted_tanggal_idx');
            $table->index(['deleted_at', 'created_at'], 'databases_deleted_created_idx');
            $table->index(['ORG_CODE', 'deleted_at', 'NAMA_CUSTOMER'], 'databases_org_deleted_customer_idx');
        });
    }

    public function down(): void
    {
        Schema::table('databases', function (Blueprint $table) {
            $table->dropIndex('databases_org_deleted_tanggal_idx');
            $table->dropIndex('databases_deleted_created_idx');
            $table->dropIndex('databases_org_deleted_customer_idx');
        });
    }
};
