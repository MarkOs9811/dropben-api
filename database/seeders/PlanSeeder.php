<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $planes = [
            [
                'slug' => 'dropb',
                'nombre' => 'DropB',
                'precio_mensual_centavos' => 0,
                'precio_anual_centavos' => 0,
                'moneda' => 'USD',
                'max_solicitudes_activas' => 5, // 3 proyectos + 2 servicios
                'max_miembros' => 2, // invitados aparte del creador (owner)
                'max_mb_archivo' => 10,
                'max_almacenamiento_mb' => 500,
                'features' => [
                    'max_proyectos' => 3,
                    'max_servicios' => 2,
                    'max_participantes' => 25,
                    'marca_propia' => false,
                    'descarga_zip' => false,
                    'soporte_prioritario' => false,
                    'ia' => false,
                    'ocr' => false,
                    'extraccion_datos' => false,
                    'feedback_auto' => false,
                ],
                'activo' => true,
            ],
            [
                'slug' => 'pro',
                'nombre' => 'DropBen Pro',
                'precio_mensual_centavos' => 1900,  // $19 USD/mes
                'precio_anual_centavos' => 18000,  // $180 USD/año ($15/mes, ahorras $48/año)
                'moneda' => 'USD',
                'max_solicitudes_activas' => null, // ilimitado
                'max_miembros' => 5, // invitados aparte del creador (owner)
                'max_mb_archivo' => 100,
                'max_almacenamiento_mb' => 51200, // 50 GB
                'features' => [
                    'max_proyectos' => null,
                    'max_servicios' => null,
                    'max_participantes' => null,
                    'marca_propia' => true,
                    'descarga_zip' => true,
                    'soporte_prioritario' => true,
                    'ia' => false,
                    'ocr' => false,
                    'extraccion_datos' => false,
                    'feedback_auto' => false,
                ],
                'activo' => true,
            ],
            [
                'slug' => 'dropbenaia',
                'nombre' => 'DropBenaIA',
                'precio_mensual_centavos' => 3900,  // $39 USD/mes
                'precio_anual_centavos' => 37200,  // $372 USD/año ($31/mes, ahorras $96/año)
                'moneda' => 'USD',
                'max_solicitudes_activas' => null, // ilimitado
                'max_miembros' => 10, // invitados aparte del creador (owner)
                'max_mb_archivo' => 100,
                'max_almacenamiento_mb' => 204800, // 200 GB
                'features' => [
                    'max_proyectos' => null,
                    'max_servicios' => null,
                    'max_participantes' => null,
                    'marca_propia' => true,
                    'descarga_zip' => true,
                    'soporte_prioritario' => true,
                    'ia' => true,
                    'ocr' => true,
                    'extraccion_datos' => true,
                    'feedback_auto' => true,
                ],
                'activo' => true,
            ],
        ];

        foreach ($planes as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
