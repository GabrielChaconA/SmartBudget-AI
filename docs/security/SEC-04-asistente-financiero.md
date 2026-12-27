# SEC-04 – Seguridad del asistente financiero (SBI-9)

El asistente usa los datos financieros del usuario, así que este cambio limita qué sale del
sistema, quién puede leerlo y qué puede responder el modelo.

## Flujo de datos

```
Navegador ──> Laravel ──> ai-service ──> Ollama local (sin internet)
                 │
                 └──> proveedores de mercado permitidos (solo símbolo o liga)
```

El modelo no navega. Laravel interpreta la pregunta con reglas fijas, consulta a un proveedor de la
lista permitida y entrega al servicio de IA solo cifras validadas.

## Medidas

| Riesgo | Medida | Archivos | Prueba |
|---|---|---|---|
| Llaves de API en el JavaScript público (V-04) | Las llaves viven solo en el backend. El frontend usa `GET /api/market/{provider}/{path}`, con sesión y límite de 120/min | `config/market.php`, `MarketGateway`, `MarketProxyController`, `frontend/src/services/*` | `test_forwards_allowed_request_with_server_side_key_and_caches_it`, `test_provider_errors_do_not_leak_key_or_body` |
| Uso del backend para llegar a otros destinos | Lista cerrada de proveedores, rutas y parámetros; lo demás se rechaza | `config/market.php`, `MarketGateway` | `test_rejects_everything_outside_the_allowlist` |
| Datos financieros enviados a terceros | A internet solo sale el símbolo o la liga. `ai-service` rechaza un Ollama remoto o modelos en la nube, y Laravel no envía datos por `http` a un host público | `MarketDataService`, `AiServiceClient`, `ai-service/app/config.py` | `test_price_question_sends_only_the_symbol_to_the_provider`, `ai-service/tests/test_advisor_chat.py` |
| Leer conversaciones o datos de otro usuario | Toda consulta se filtra por el usuario de la sesión (404 si es ajena). El contexto no incluye nombre ni correo | `AiChatController`, `FinancialContextBuilder` | `test_cannot_read_write_or_delete_another_users_conversation`, `test_context_has_only_own_data_and_no_identity` |
| Copia de la base de datos expuesta | Mensajes y títulos cifrados con `APP_KEY` | `EncryptedText`, `Conversation`, `Message` | `test_messages_are_encrypted_at_rest_and_old_plaintext_rows_still_work` |
| Uso sin consentimiento | El usuario puede desactivar el asistente; desactivado no se envía nada | `AiSettingsController`, `ChatService` | `test_disabled_ai_sends_nothing_anywhere` |
| Abuso o saturación | 6 mensajes/min, 150/día y una respuesta a la vez por usuario | `SecurityServiceProvider`, `ChatService` | `test_is_rate_limited_per_user`, `test_only_one_reply_at_a_time` |
| Instrucciones ocultas en nombres de cajas o gastos | Etiquetas saneadas antes del prompt; la respuesta se muestra como texto, sin HTML | `ai-service/app/schemas/context.py`, `ChatView.vue` | `ai-service/tests/test_advisor_chat.py` |
| Opiniones o cifras inventadas | Precios y marcadores por plantilla; el texto del modelo pasa por filtros | `ai-service/app/services/guards.py` | `ai-service/tests/test_advisor_chat.py` |

## Configuración necesaria

- `backend/.env`: `FINNHUB_API_KEY`, `FMP_API_KEY`, `ODDS_API_KEY`, `API_SPORTS_KEY`,
  `SPORTMONKS_API_KEY`, `AI_SERVICE_URL`, `AI_SERVICE_TOKEN`.
- `ai-service/.env`: el mismo `AI_SERVICE_TOKEN`. El valor de ejemplo no se acepta.
- Conservar `APP_KEY`: si se pierde o se cambia sin `APP_PREVIOUS_KEYS`, los mensajes guardados no
  se pueden leer.
- Eliminar las variables `VITE_*` de llaves en el frontend y en el hosting.

## Pendiente

- **V-04:** rotar todas las llaves que estuvieron en `VITE_*`. Moverlas no invalida las ya expuestas.
- **V-05 (b):** el token de sesión sigue en `localStorage`.
- **V-10:** eliminar el *upload preset* de Cloudinary.
- **V-11:** quedan 4 avisos altos de `npm audit` en la cadena de compilación
  (`vite → stylus → css → … → decode-uri-component`); falta `composer audit`.
- **V-16:** Policies y FormRequests en las rutas anteriores a este cambio.
- Los filtros de opiniones son reglas de texto: conviene ampliar los casos de prueba con uso real.
