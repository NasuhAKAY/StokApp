<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            // Hareketi olan ürün silinemez: FK RESTRICT.
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            // Tam sayı, sıfırdan farklı (aşağıdaki CHECK ile de zorlanır).
            $table->integer('qty');
            $table->string('reason');
            $table->string('ref_type');
            $table->string('ref_id');
            // Güncellenmez: yalnızca created_at.
            $table->timestamp('created_at')->useCurrent();

            // Aynı (ref_type, ref_id, product_id, reason) ikinci kez gelirse
            // stok değişmesin: StockService bu anahtarı idempotency olarak kullanır.
            $table->unique(['ref_type', 'ref_id', 'product_id', 'reason'], 'stock_movements_ref_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            // PostgreSQL: qty <> 0 ve UPDATE/DELETE yasağı trigger ile zorlanır.
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_qty_nonzero CHECK (qty <> 0)');

            DB::statement(<<<'SQL'
                CREATE OR REPLACE FUNCTION prevent_stock_movement_mutation()
                RETURNS trigger
                LANGUAGE plpgsql
                AS $$
                BEGIN
                    RAISE EXCEPTION 'stock_movements are immutable';
                END;
                $$;
            SQL);

            DB::statement('CREATE TRIGGER stock_movements_no_update BEFORE UPDATE ON stock_movements FOR EACH ROW EXECUTE FUNCTION prevent_stock_movement_mutation()');
            DB::statement('CREATE TRIGGER stock_movements_no_delete BEFORE DELETE ON stock_movements FOR EACH ROW EXECUTE FUNCTION prevent_stock_movement_mutation()');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS prevent_stock_movement_mutation() CASCADE');
        }
    }
};
