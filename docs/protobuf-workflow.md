# Protobuf Workflow

## Canonical Contract

The only canonical protobuf contract in this repository is:

- `contracts/user/v1/user.proto`

All service and message changes must start there.

## Current Runtime Model

### Laravel

Laravel uses generated PHP gRPC artifacts stored in:

- `laravel/app/Grpc/User/V1`
- `laravel/app/Grpc/GPBMetadata/User/V1`

These files are generated output and should not be edited manually.

### grpc-user-service

`grpc-user-service` does not use generated stubs. It loads the canonical proto at runtime through `@grpc/proto-loader`:

- `grpc-user-service/server.js`

That means Node changes usually require only `.proto` updates, not code generation.

## Regenerating PHP Artifacts

### Prerequisites

- `protoc`
- `grpc_php_plugin`

You can override their paths with environment variables:

- `PROTOC_BIN`
- `GRPC_PHP_PLUGIN`

### PowerShell

```powershell
./scripts/generate-php-grpc.ps1
```

### sh

```sh
./scripts/generate-php-grpc.sh
```

## When To Regenerate

Regenerate PHP artifacts whenever `contracts/user/v1/user.proto` changes in a way that affects:

- messages
- enums
- service methods

## Commit Rules

- Commit `.proto` changes together with regenerated PHP artifacts
- Do not hand-edit generated PHP files
- Do not generate Node artifacts unless the runtime model changes away from `proto-loader`

## Verification

After changing the contract:

1. Regenerate PHP artifacts
2. Rebuild or restart services if needed
3. Verify:
   - `POST /users`
   - `GET /users/{id}`
4. If the contract changed structurally, review:
   - `laravel/app/Services/UserGrpcService.php`
   - `grpc-user-service/server.js`
