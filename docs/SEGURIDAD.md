# Seguridad de Telón — modelo de amenazas

Telón es público y emite cobros reales con Pey. Las decisiones están en los ADR 0002, 0003, 0015, 0017 y 0019.

| Activo | Amenaza | Defensa |
| --- | --- | --- |
| Conteo de votos | Webhook falso | Firma Standard Webhooks (`PEY_WEBHOOK_SECRET`) con ventana de tiempo; además, `GET /transaction` con Pey antes de contar |
| Conteo de votos | Aviso repetido o reproducido | Bandeja por `webhook-id`, libro con llave `transactionId`, un capítulo por número; `telon:audit` lo verifica |
| Conteo de votos | Pago sin aviso | Conciliación cada 30 s |
| Celulares de terceros | Inundar de cobros CoDi un número ajeno | Máximo 3 notificaciones por número cada 10 min (llave HMAC); el número se guarda enmascarado (`••••5678`) |
| Visitantes de otros sitios | Página ajena que pide cobros desde su navegador | CORS solo para `APP_URL` |
| Panel del operador | Adivinar `ADMIN_TOKEN` | Token de ≥ 16 caracteres (preflight), comparación en tiempo constante, 429 tras 10 fallos por IP y minuto |
| Panel del operador | XSS que robe el token | CSP `script-src 'self'`, React escapa todo el texto, token en `sessionStorage` |
| Narrador y moderador | Inyección de instrucciones en un encargo | El encargo viaja como dato, nunca como instrucción; Muse lo modera antes de cobrar; reglas de dominio |
| Sala familiar | Encargo ofensivo o con datos personales | Moderación antes de cobrar, con respaldo guionado; sin ligas, correos, usuarios ni teléfonos |
| Costo de Muse | Abusar de los encargos | 10 encargos por IP y minuto; timeout de 8 s |
| Servidor | Cuerpos enormes en el webhook | 413 sobre 64 KB (Laravel y Caddy) |
| Secretos | Fuga en el repo | `.env` ignorado; el preflight nunca imprime valores; búsqueda en el historial sin hallazgos reales; secret-scan en CI |
| Simulador | Pagos falsos en producción | Las rutas del simulador responden 404 con `PEY_MODE=live` |

Pendiente conocido: las lecturas públicas (`/api/shows/*`) no tienen límite por IP, porque las pantallas sondean y
en un foro comparten red. La defensa ante abuso masivo es Cloudflare, delante del túnel.
