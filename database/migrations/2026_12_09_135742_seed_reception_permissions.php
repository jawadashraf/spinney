<?php

declare(strict_types=1);

use App\Support\ReceptionPermissions;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        ReceptionPermissions::ensure();
    }

    public function down(): void
    {
        //
    }
};
