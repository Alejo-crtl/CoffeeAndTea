<?php
/**
 * BLOQUE B10 · DOCUMENTACIÓN, ANEXOS Y VIDEO
 * Qué hace: catálogo de documentos descargables de la carpeta anexos/.
 * Funciones: listaAnexos().
 * Páginas: anexos.php, descargar-anexo.php.
 * Pruebas: CP-048.
 */
declare(strict_types=1);

/**
 * @return array<string,array{titulo:string,descripcion:string,archivo:string,tipo:string,mime:string}>
 */
function listaAnexos(): array
{
    return [
        'pac' => [
            'titulo'      => 'PAC — Plan de aseguramiento de calidad',
            'descripcion' => 'Plan, riesgos, casos de prueba, trazabilidad, RBAC y resultados de calidad v1.3.',
            'archivo'     => 'PAC_Plan_Aseguramiento_Calidad_Coffeeandtea_v1.3.docx',
            'tipo'        => 'Word',
            'mime'        => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
        'srs' => [
            'titulo'      => 'SRS — Especificación de requisitos',
            'descripcion' => 'Requisitos funcionales y no funcionales del sistema final v1.4.',
            'archivo'     => 'SRS_CoffeeAndTea_v1.4.docx',
            'tipo'        => 'Word',
            'mime'        => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
        'mer' => [
            'titulo'      => 'MER — Modelo entidad-relación',
            'descripcion' => 'Entidades (15 tablas), 19 relaciones FK, diccionario de datos, 28 índices y triggers v1.4.',
            'archivo'     => 'Documentacion_MER_CoffeeAndTea_v1.4.docx',
            'tipo'        => 'Word',
            'mime'        => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
        'diagrama' => [
            'titulo'      => 'Diagrama MER editable',
            'descripcion' => 'Diagrama de las 15 tablas y 19 relaciones FK para abrir en diagrams.net / draw.io.',
            'archivo'     => 'Diagrama_MER_CoffeeAndTea_v1.4.drawio',
            'tipo'        => 'Draw.io',
            'mime'        => 'application/xml',
        ],
        'script_bd' => [
            'titulo'      => 'Script de base de datos',
            'descripcion' => 'Esquema completo de PostgreSQL: 15 tablas, triggers, 28 índices y procedimientos.',
            'archivo'     => 'script_bd.sql',
            'tipo'        => 'SQL',
            'mime'        => 'application/sql; charset=UTF-8',
        ],
        'log' => [
            'titulo'      => 'Log de errores y sugerencias',
            'descripcion' => 'Errores corregidos (INC-001 a INC-023), limitaciones actuales y propuestas de mejora v1.3.',
            'archivo'     => 'Log_Errores_Sugerencias_Coffeeandtea_v1.3.docx',
            'tipo'        => 'Word',
            'mime'        => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
    ];
}
