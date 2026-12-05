# VELO — Identity & Driver Service (`Velo-identity-driver-service`)

Serviço centralizado de Identidade (**IdP OIDC/JWT**), gestão de contas, rotação de refresh tokens, blacklist de revogação em tempo real e fluxo transacional de aprovação de motoristas do ecossistema **VELO**.

---

## Stack & Segurança
- **Linguagem / Framework:** PHP 8.4 + Laravel 13
- **Banco de Dados:** PostgreSQL 15 dedicado (`velo_identity`)
- **Hash de Senhas:** `Argon2id` (`HASH_DRIVER=argon2id`)
- **JWT Assimétrico:** **RS256** (`firebase/php-jwt`) com par de chaves RSA-2048 gerado automaticamente em runtime pelo `entrypoint.sh` no volume `velo-identity-keys` (`/var/www/html/storage/keys/{private,public}.key`, fora do Git)
- **Claims emitidas:** `iss` (`velo-identity`), `aud` (`velo-ecosystem`), `sub`, `iat`, `exp`, `jti`, `role`, `roles`, `email`
- **Refresh Rotation & Blacklist:** Refresh tokens armazenados com hash SHA-256 em `refresh_tokens` (invalidados a cada uso) e revogação imediata de `jti` no `/auth/logout` via cache
- **Container:** Non-root (`USER www-data`), migrations e seed idempotente no boot

---

## Diagrama UML de Classes (Camadas & Segurança)

```mermaid
classDiagram
    class AuthController {
        -JwtService jwtService
        +login(LoginRequest) JsonResponse
        +refresh(RefreshTokenRequest) JsonResponse
        +logout(Request) JsonResponse
        +verify(Request) JsonResponse
        +certs() JsonResponse
        +publicKey() JsonResponse
    }

    class UserController {
        +register(RegisterUserRequest) JsonResponse
        +verifyEmail(VerifyEmailRequest) JsonResponse
    }

    class MeController {
        +show(Request) JsonResponse
        +update(UpdateProfileRequest) JsonResponse
        +updatePassword(UpdatePasswordRequest) JsonResponse
        +sessions(Request) JsonResponse
        +revokeSession(Request, string) JsonResponse
        +destroy(Request) JsonResponse
    }

    class DriverIdentityController {
        -DriverApprovalUseCase approvalUseCase
        +approveDriver(Request, string) JsonResponse
    }

    class JwtAuthMiddleware {
        -JwtService jwtService
        +handle(Request, Closure) Response
    }

    class RequireRoleMiddleware {
        +handle(Request, Closure, string... roles) Response
    }

    class JwtService {
        +issueToken(User) array
        +verifyToken(string) object
        +revokeJti(string, int) void
        +isRevoked(string) bool
        +getJwks() array
    }

    class DriverApprovalUseCase {
        -DriverRepositoryInterface driverRepository
        +approveDriver(string) void
        +rejectDriver(string) void
        +suspendDriver(string) void
    }

    class DriverRepositoryInterface {
        <<interface>>
        +findById(string) Driver?
        +updateStatusSafe(string, string, string, array) Driver?
    }

    class EloquentDriverRepository {
        +findById(string) Driver?
        +updateStatusSafe(string, string, string, array) Driver?
    }

    class Driver {
        <<entity>>
        +string id
        +string status
        +string? document_verified_at
    }

    AuthController --> JwtService
    JwtAuthMiddleware --> JwtService
    DriverIdentityController --> DriverApprovalUseCase
    DriverApprovalUseCase --> DriverRepositoryInterface
    EloquentDriverRepository ..|> DriverRepositoryInterface
    EloquentDriverRepository --> Driver
```

---

## Estrutura de Diretórios

```text
Velo-identity-driver-service/
├── Dockerfile                          # Imagem PHP 8.4 CLI não-root (USER www-data)
├── entrypoint.sh                       # Gera chaves RSA, aguarda Postgres, roda migrate + seed
├── .dockerignore / .env.example
├── bootstrap/app.php                   # Prefixo api/v1 e registro de middlewares jwt.auth e role
├── routes/api.php                      # Rotas REST de /users, /auth, /me e /drivers
├── app/
│   ├── Application/
│   │   ├── UseCases/DriverApprovalUseCase.php
│   │   └── Exceptions/DriverStatusTransitionException.php
│   ├── Domain/
│   │   ├── Entities/Driver.php
│   │   └── Repositories/DriverRepositoryInterface.php
│   └── Infrastructure/
│       ├── Security/JwtService.php
│       ├── Http/
│       │   ├── Controllers/{Auth,User,Me,DriverIdentity}Controller.php
│       │   ├── Middleware/{JwtAuthMiddleware,RequireRoleMiddleware}.php
│       │   └── Requests/*Request.php
│       └── Persistence/
│           ├── Eloquent/{User,Driver}.php
│           └── Repositories/EloquentDriverRepository.php
├── database/
│   ├── migrations/                     # users, cache, jobs, drivers, vehicles, refresh_tokens
│   └── seeders/DatabaseSeeder.php      # Contas demo: admin, driver, passenger
└── tests/Feature/
    ├── AuthJwtSecurityTest.php
    └── DriverApprovalIntegrationTest.php
```

---

## Variáveis de Ambiente

| Variável | Padrão | Descrição |
|---|---|---|
| `DB_HOST` / `DB_PORT` | `velo-postgres-identity` / `5432` | Host/porta do PostgreSQL dedicado |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `velo_identity` / `velo_identity_user` | Credenciais do banco |
| `HASH_DRIVER` | `argon2id` | Algoritmo de hash de senhas |
| `JWT_ISSUER` | `velo-identity` | Claim `iss` assinada no JWT |
| `JWT_AUDIENCE` | `velo-ecosystem` | Claim `aud` assinada no JWT |

---

## Endpoints e Exemplos `curl` (via API Gateway)

| Método | Rota | Autenticação / RBAC | Descrição |
|---|---|---|---|
| `POST` | `/api/v1/users/register` | Público | Cadastro (`role` restrito a `passenger` ou `driver`; `admin` retorna `422`) |
| `POST` | `/api/v1/auth/login` | Público (Rate Limit no Gateway) | Emite `access_token` (RS256) e `refresh_token` |
| `POST` | `/api/v1/auth/refresh` | Público | Rotaciona `refresh_token` e revoga o anterior |
| `POST` | `/api/v1/auth/logout` | `jwt.auth` | Revoga `jti` na blacklist e revoga refresh tokens |
| `GET` | `/api/v1/auth/certs` | Público (JWKS) | Conjunto de chaves públicas RSA (`kty`, `alg`, `kid`, `n`, `e`) |
| `GET` | `/api/v1/auth/verify` | **Interno (`internal-net`)** | Introspecção síncrona de token + blacklist (`200` / `401`) |
| `GET` | `/api/v1/me` | `jwt.auth` | Perfil autenticado (`PATCH /`, `PUT /password`, `GET /sessions`, `DELETE /account`) |
| `POST` | `/api/v1/drivers/{id}/approve` | `jwt.auth` + `role:admin` | Aprovação concorrente com lock otimista (`200` / `409`) |

```bash
# Login
curl -s -X POST http://localhost/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"passenger@velo.com","password":"Password123!"}'

# Perfil autenticado
curl -s http://localhost/api/v1/me -H "Authorization: Bearer $TOKEN"

# Chave pública JWKS
curl -s http://localhost/api/v1/auth/certs
```

---

## Execução e Testes

```bash
# Via Docker Compose (recomendado)
cd ../Velo-infra && docker compose up -d --build identity-driver

# Suite PHPUnit (8 testes / 31 asserções — SQLite in-memory)
php artisan test
```
