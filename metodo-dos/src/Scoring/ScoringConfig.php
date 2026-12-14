<?php
declare(strict_types=1);

/**
 * Método DOS® — Toda la configuración tuneable del scoring IOI®.
 * Cambiar pesos, valor/hora, semanas o rangos NO requiere tocar IOIEngine.
 */
final class ScoringConfig
{
    /** Pesos de las 4 fases del IOI®. Suman 1.0. */
    public const PHASE_WEIGHTS = ['A' => 0.35, 'B' => 0.30, 'C' => 0.20, 'D' => 0.15];

    /** Valor/hora administrativo-operativo AR (ARS). Configurable. */
    public const HOURLY_RATE_ARS = 7000;

    /** Semanas laborales al año (descuenta vacaciones/feriados). */
    public const WEEKS_PER_YEAR = 48;

    /** Puntaje máximo de cada pregunta del wizard (todas las opciones van de 0 a 4). */
    public const QUESTION_MAX = 4;

    /**
     * Preguntas del wizard. El navegador manda solo la opción elegida; el puntaje se resuelve
     * acá, así nadie puede inventarse un IOI®. 'allowed' = opciones válidas (el value del radio
     * es su puntaje de oportunidad). 'critical' = entra al ranking de puntos críticos
     * (se excluye la fase D: describe al comprador, no a la operación).
     */
    public const QUESTIONS = [
        'a2' => ['phase' => 'A', 'critical' => true,  'label' => 'Tareas repetitivas frecuentes',        'allowed' => [0, 1, 3, 4]],
        'a3' => ['phase' => 'A', 'critical' => true,  'label' => 'Errores y reprocesos',                  'allowed' => [0, 2, 4]],
        'b1' => ['phase' => 'B', 'critical' => true,  'label' => 'Volumen de consultas sin sistematizar', 'allowed' => [1, 2, 3, 4]],
        'b2' => ['phase' => 'B', 'critical' => true,  'label' => 'Escala del equipo sin automatizar',     'allowed' => [1, 2, 3, 4]],
        'b3' => ['phase' => 'B', 'critical' => true,  'label' => 'Base de clientes sin CRM',              'allowed' => [1, 2, 3, 4]],
        'c1' => ['phase' => 'C', 'critical' => true,  'label' => 'Uso de CRM',                            'allowed' => [0, 1, 3, 4]],
        'c2' => ['phase' => 'C', 'critical' => true,  'label' => 'Automatización de canales',             'allowed' => [0, 1, 3, 4]],
        'c3' => ['phase' => 'C', 'critical' => true,  'label' => 'Procesos internos manuales',            'allowed' => [0, 1, 3, 4]],
        'd1' => ['phase' => 'D', 'critical' => false, 'label' => 'Urgencia del cambio',                   'allowed' => [0, 2, 3, 4]],
        'd2' => ['phase' => 'D', 'critical' => false, 'label' => 'Poder de decisión',                     'allowed' => [1, 2, 3, 4]],
        'd3' => ['phase' => 'D', 'critical' => false, 'label' => 'Disposición a agendar',                 'allowed' => [0, 2, 3, 4]],
    ];

    /** Rangos de veredicto, inclusivos, ordenados de mayor a menor. */
    public const VERDICT_RANGES = [
        ['min' => 90, 'max' => 100, 'titulo' => 'Transformación Inmediata',
         'mensaje' => 'Tu operación está madura para transformarse ya. El retorno de automatizar es inmediato.'],
        ['min' => 75, 'max' => 89, 'titulo' => 'Alto Potencial',
         'mensaje' => 'Hay un encaje fuerte. Con foco en los puntos críticos, el impacto llega rápido.'],
        ['min' => 60, 'max' => 74, 'titulo' => 'Potencial Progresivo',
         'mensaje' => 'Buen potencial por etapas. Conviene priorizar y avanzar de forma progresiva.'],
        ['min' => 40, 'max' => 59, 'titulo' => 'Ordenamiento Estructural',
         'mensaje' => 'Primero conviene ordenar procesos base antes de escalar con automatización.'],
        ['min' => 0, 'max' => 39, 'titulo' => 'Baja Prioridad',
         'mensaje' => 'Hoy el margen de mejora por automatización es acotado. Revisemos en unos meses.'],
    ];
}
