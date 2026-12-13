# Cambios

## 0.1.0 (2026-12-12)

- Cambio incompatible: los lotes solo se crean con un ZIP o varios archivos (`multipart`). Se quitan NDJSON, XML/JSON únicos con división por XPath, los consolidados y la descarga del resultado del lote.
- Primera versión: documentos, `render`, trabajos (`waitForCompletion`), plantillas, consumo, lotes y verificación de webhooks.
- Reintentos con retroceso exponencial (hasta 60 s por espera) y `Retry-After`, `Idempotency-Key` automático y excepción tipada `SigixoApiException`.
- Cliente HTTP inyectable (PSR-18 / PSR-17), con Guzzle por defecto.
