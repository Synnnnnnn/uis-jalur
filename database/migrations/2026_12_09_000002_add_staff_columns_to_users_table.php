<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every user is a staff member. Whether someone is a PYD, PP1 or PP2 is decided per
     * evaluation (see evaluations.pp1_id / pp2_id), never by a global role. Only admin is global.
     *
     * grade and position hold the CURRENT HR values; each evaluation keeps its own snapshot.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('staff_no', 20)->nullable()->unique()->after('id');
            $table->foreignId('faculty_id')->nullable()->after('email')->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->after('faculty_id')->constrained()->nullOnDelete();
            $table->string('grade', 10)->nullable()->after('department_id');     // DK41, DK45, DK52, DK54, JUSA
            $table->string('position')->nullable()->after('grade');               // e.g. Pensyarah Kanan, Ketua Jabatan, Dekan
            $table->boolean('is_admin')->default(false)->after('position');
            $table->boolean('is_active')->default(true)->after('is_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('faculty_id');
            $table->dropUnique(['staff_no']);
            $table->dropColumn(['staff_no', 'grade', 'position', 'is_admin', 'is_active']);
        });
    }
};
