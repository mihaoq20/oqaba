<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Binary tree node for each user. A user sits in exactly one node;
     * `parent_id` is a self-reference to the sponsor's node and `position`
     * records which leg (left/right) of the parent this node occupies.
     * Volumes are cumulative purchase volume of the corresponding subtree.
     */
    public function up(): void
    {
        Schema::create('binary_tree', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('binary_tree')->nullOnDelete();
            $table->string('position')->default('root'); // root | left | right
            $table->unsignedInteger('level')->default(0);
            $table->decimal('personal_volume', 14, 2)->default(0);
            $table->decimal('left_volume', 14, 2)->default(0);
            $table->decimal('right_volume', 14, 2)->default(0);
            $table->timestamps();

            $table->index(['parent_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('binary_tree');
    }
};
