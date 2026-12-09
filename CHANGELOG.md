# Cambios

Formato: [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). Commits: Conventional Commits.

## [1.0.0] — 2026-12-08 · Versión para la demo del Hackatón México 2026

Doce iteraciones, cada una con pruebas, ADR y despliegue en nitro-lab.

### Agregado
- **Núcleo** (`61d0a04`): cada pago CoDi es un voto. Confirmación con Pey, idempotencia en 3 capas,
  conciliación, simulador de Pey, cierre por meta, tiempo o a mano, y narrador con respaldo (ADR 0001–0006).
- **Pantallas** (`a3e4fc7`): escenario, voto desde el celular y operador. Reverb con bitácora de respaldo y
  accesibilidad WCAG 2.2 AA (ADR 0007–0008).
- **Capas del reto** (`50fb702`): mural colectivo, música que responde al dinero y evals del narrador
  (ADR 0009–0011).
- **Muse e infraestructura** (`a98ca47`): narrador Meta Muse, imagen FrankenPHP con 4 roles y despliegue en el
  homelab (ADR 0012–0013).
- **Escenario** (`e1d6d67`): ilustraciones con Muse Image, aviso de CoDi sin activar, estado de los servicios y
  público simulado (ADR 0014).
- **Ensayo general** (`499bcc7`): prueba de carga con k6, `telon:audit`, CSP, «llévate la historia» y guion de la
  demo (ADR 0015).
- **Pago con tarjeta** (`2513568`): liga de pago de Pey para quien no tiene CoDi (ADR 0016).
- **Encargos del público** (`720c58e`): caso 15; Muse modera antes de cobrar (ADR 0017).
- **Los números de la función** (`0dce247`): en vivo y como créditos al final (ADR 0018).
- **Listo para la sala** (`c4727ee`): vista previa Open Graph y modo proyector (ADR 0020).
- **Cierre**: CI del hub instalado (`.github/workflows/ci.yml`), arquitectura y changelog al día.

### Corregido
- `5d5ce67`: `composer dev` sin `@laravel/multiplex`; se quitaron del repo los archivos de Laravel Boost.
- `499bcc7`: con rutas en caché, cada voto respondía 500 en producción (limitador en `then:`).
- `bec3c2f` y `edab0d8`: CORS abierto, límites por celular y por operador, tope de webhooks y modelo de amenazas
  (ADR 0019).

### Verificado con servicios reales
- Muse (2026-12-09): narrador 1.000 en los evals (p50 8.3 s) y moderación de encargos 8 de 8 (ADR 0012 y 0017).

### Pendiente fuera del código
- Ensayo con un cargo real de $1: por CoDi cuando Pey lo active, o ya mismo con tarjeta (`docs/DESPLIEGUE.md` §6).
- Revisar en un celular real la vista previa de la liga y, en el proyector, que la pantalla no se apague.
