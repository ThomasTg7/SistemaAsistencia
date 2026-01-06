<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('postulaciones', function (Blueprint $table) {
            $table->id();
            $table->string('cargo', 100);
            $table->string('nombres', 100);
            $table->string('apellidos', 100);
            $table->string('rut', 15)->unique();
            $table->date('fecha_nacimiento');
            $table->enum('preferencia_turno', ['Día','Noche','Ambos']);
            $table->string('ciudad_residencia', 100);
            $table->string('direccion', 150)->nullable();
            $table->string('numero_contacto', 20);
            $table->string('correo_electronico', 120)->nullable();
            $table->string('afp', 100)->nullable();
            $table->enum('sistema_salud', ['FONASA','ISAPRE']);
            $table->string('nacionalidad', 50)->nullable();
            $table->string('numero_calzado', 10)->nullable();
            $table->string('talla_ropa', 10)->nullable();
            $table->string('cv', 255)->nullable(); // ruta del archivo PDF (disk "public")
            $table->text('comentarios')->nullable();
            $table->boolean('trabajo_con_nosotros')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('postulaciones');
    }
};
