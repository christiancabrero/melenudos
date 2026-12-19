# ADR 0001 · Restricciones revisadas tras validar el análisis

- **Fecha:** 2026-11-04
- **Estado:** Aceptada
- **Origen:** validación de requisitos tras revisar `01-analisis-tecnico.md`

## Cambios respecto al análisis técnico

| Tema | Análisis 01 | Valor vigente |
|---|---|---|
| Disco libre | 33 GB (riesgo crítico) | **190 GB libres** (verificado `df -h`, 2026-11-04). Riesgo **reducido a medio**: seguir limpiando transcodes y monitorizar. |
| Ancho de banda | Subida doméstica = posible cuello | **Fibra 1 Gbit**. Riesgo **bajo** a esta escala. |
| CPU / escala | M1, posible límite en transcodificación | **< 10 usuarios** al inicio; si escala, migración a **Mac mini M4**. La CPU no es una restricción de diseño. |
| Usuarios SSE simultáneos | 5–20 | **< 10**. Pool SSE dimensionado a 20 workers máx. (holgado). |

## Consecuencias

- Se mantiene la política «no transcodificar preventivamente» por **principio de diseño** (reglas del proyecto), no por falta de disco.
- La migración M1 → M4 debe ser trivial: sin rutas absolutas en código, todo en `.env`; BD y `storage/` exportables. Documentado en `docs/setup/`.
- Se descarta cualquier optimización pensada para > 50 usuarios (regla 14: sin optimizaciones prematuras).
