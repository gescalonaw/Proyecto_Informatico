# Calibración del hash de contraseñas (Argon2id, RNF-S-1)

**Qué se decidió:** Argon2id con m = 19.456 KiB (19 MiB), t = 2, p = 1, los mínimos de la guía OWASP
(Password Storage Cheat Sheet). Estaba como bcrypt; ahora la configuración está en `pos-prototipo/config/hashing.php`.

**Cómo se midió:** `php poc/hash/calibrar_argon2id.php 30` (30 repeticiones de `password_hash` y `password_verify` por configuración).

**Resultado (PHP 8.5.12 en Windows, notebook de Pablo, 30 repeticiones):**

| Configuración | hash med | hash p95 | verify med | verify p95 |
|---|---|---|---|---|
| Argon2id m=19456 t=2 p=1 (elegida) | 30,5 ms | 33,0 ms | 30,7 ms | 32,9 ms |
| Argon2id m=12288 t=3 p=1 | 26,7 ms | 31,3 ms | 26,8 ms | 30,3 ms |
| Argon2id m=9216 t=4 p=1 | 24,9 ms | 26,6 ms | 24,9 ms | 26,4 ms |
| Argon2id m=7168 t=5 p=1 | 23,6 ms | 25,3 ms | 23,3 ms | 24,0 ms |
| Argon2id m=65536 t=4 p=1 (defecto Laravel) | 203,4 ms | 212,6 ms | 204,1 ms | 216,6 ms |
| bcrypt cost=12 (antes) | 193,6 ms | 195,7 ms | 193,5 ms | 195,7 ms |

Medición de contraste en un servidor de nube de 2 núcleos (PHP 8.3.6): la configuración elegida dio 22,2 ms (hash) y 22,2 ms (verify), y el bcrypt, ≈ 196 ms.
Repetir en el VPS objetivo cuando exista.

**Lectura:**
- Con los mínimos OWASP, la verificación tarda ≈ 31 ms (p95 ≈ 33 ms): el login queda muy por debajo de 1 s (criterio de la E2).
- Es unas 6 veces más rápido que el bcrypt anterior (≈ 194 ms). Eso no significa que sea más débil: Argon2id exige memoria
  (19 MiB por verificación), que es lo que encarece los ataques con GPU. Hay margen para subir parámetros si se quiere más costo para un
  atacante (el defecto de Laravel, m = 64 MiB y t = 4, tarda ≈ 204 ms).
- Memoria: cada login simultáneo usa m. Con 2 workers, ≈ 38 MiB como máximo en login.
- Límites: la medición es de un notebook, no del VPS objetivo; el tiempo total del login incluye además la consulta y el token.
  Lo que sigue sin implementarse es **MFA (TOTP)**: se declara como no cumplido en RNF-S-1.

**Cambios en el código:** `config/hashing.php` (nuevo), `app/Support/ClaveRelleno.php` (hash de relleno ahora Argon2id; antes un hash bcrypt fijo
en dos controladores), `tests/Feature/HashClavesTest.php` (4 pruebas) y una línea en `.env.example`.
