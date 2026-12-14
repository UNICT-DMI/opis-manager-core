<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDocenteFotoTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        /**
         * Foto ufficiali dei docenti, prese dai siti dei dipartimenti dal
         * comando docenti:foto. Il docente è identificato dallo stesso id
         * (slug) usato dalle API dei docenti.
         */
        Schema::create('docente_foto', function (Blueprint $table) {
            $table->string('docente')->primary();
            $table->string('nome');
            $table->string('foto_url', 512);
            $table->string('profilo_url', 512);
            $table->string('sito');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('docente_foto');
    }
}
