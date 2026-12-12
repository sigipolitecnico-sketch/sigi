<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION sigi_prohibir_borrado() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'SIGI: prohibido eliminar fisicamente registros de la tabla %', TG_TABLE_NAME;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION sigi_prohibir_modificacion() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'SIGI: la tabla % es de solo agregar; no se modifican registros', TG_TABLE_NAME;
END;
$$ LANGUAGE plpgsql;
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS sigi_prohibir_modificacion() CASCADE');
        DB::unprepared('DROP FUNCTION IF EXISTS sigi_prohibir_borrado() CASCADE');
    }
};
