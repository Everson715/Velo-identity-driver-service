# VELO — Identity & Driver Service (`Velo-identity-driver-service`)

Serviço centralizado de Identidade (IdP OIDC/JWT), gestão de usuários, sessões/refresh tokens e aprovação concorrente de motoristas do ecossistema **VELO**.

## Stack & Segurança
- **Linguagem / Framework:** PHP 8.4 + Laravel 13
- **Banco de Dados:** PostgreSQL 15 dedicado (`velo_identity`)
- **Criptografia de Senhas:** `Argon2id` (`HASH_DRIVER=argon2id`)
- **JWT:** Assinatura assimétrica **RS256** (`firebase/php-jwt`) com chaves RSA-2048 geradas em runtime pelo `entrypoint.sh` no volume `velo-identity-keys` (nunca versionadas no Git)
- **Claims emitidas:** `iss` (`velo-identity`), `aud` (`velo-ecosystem`), `sub`, `iat`, `exp`, `jti`, `role`, `roles`, `email`
- **Revogação & Sessões:** Refresh tokens persistidos com hash SHA-256 na tabela `refresh_tokens` com rotação no `/auth/refresh` e blacklist de `jti` em tempo real no `/auth/logout`
- **Container:** Non-root (`USER www-data`), migrations e seed automáticos no boot

## Arquitetura em Camadas
- **Aplicação (`app/Application`, `app/Infrastructure/Http`):** `DriverApprovalUseCase`, controllers REST, FormRequests com validação estrita (`role` restrito a `in:passenger,driver`) e middlewares `JwtAuthMiddleware` (`jwt.auth`) e `RequireRoleMiddleware` (`role:*`).
- **Domínio (`app/Domain`):** Entidade `Driver` e contrato `DriverRepositoryInterface`.
- **Infraestrutura (`app/Infrastructure/Persistence`, `app/Infrastructure/Security`):** `JwtService`, modelos Eloquent (`User`, `Driver`) e `EloquentDriverRepository` com lock otimista condicional (`updateStatusSafe`).

## Principais Endpoints (via API Gateway `/api/v1`)

| Método | Rota | Acesso | Descrição |
|---|---|---|---|
| `POST` | `/api/v1/users/register` | Público | Cadastro de `passenger` ou `driver` (bloqueia `admin` com `422`) |
| `POST` | `/api/v1/auth/login` | Público (rate-limited no Gateway) | Emite `access_token` (RS256) e `refresh_token` |
| `POST` | `/api/v1/auth/refresh` | Público | Rotaciona `refresh_token` e emite novo par de tokens |
| `POST` | `/api/v1/auth/logout` | JWT (`jwt.auth`) | Revoga `jti` na blacklist e invalida refresh tokens |
| `GET` | `/api/v1/auth/certs` | Público (JWKS) | Expõe chaves públicas RSA (`kty`, `alg`, `kid`, `n`, `e`) |
| `GET` | `/api/v1/auth/verify` | **Interno (`internal-net`)** | Introspecção síncrona de token + checagem de blacklist |
| `GET` | `/api/v1/me` | JWT (`jwt.auth`) | Perfil do usuário autenticado (também `PATCH /`, `PUT /password`, `GET /sessions`, `DELETE /account`) |
| `POST` | `/api/v1/drivers/{driverId}/approve` | JWT + **`ADMIN`** | Aprovação de motorista protegida contra race condition (`409 Conflict`) |

## Testes Automatizados (PHPUnit)

```bash
php artisan test
```
Inclui `AuthJwtSecurityTest` (bloqueio de role injection, JWKS, refresh rotation e revogação de `jti`) e `DriverApprovalIntegrationTest` (RBAC `401`/`403`, aprovação `200` e conflito concorrente `409`).
