# Task API

[![tests](https://github.com/mandlamazone-cmd/laravel-task-api/actions/workflows/tests.yml/badge.svg)](https://github.com/mandlamazone-cmd/laravel-task-api/actions/workflows/tests.yml) ![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777bb4) ![Laravel 13](https://img.shields.io/badge/Laravel-13-ff2d20) ![License: MIT](https://img.shields.io/badge/license-MIT-green)

A small REST API for a team task tracker, written the way I would write one for production: Laravel 13, Sanctum tokens, policies, idempotent creates and 105 tests.

![The generated API documentation, open on the endpoint that creates a task](docs/screenshots/api-docs-create-task.png)

The domain is simple on purpose. Users create projects, invite teammates and track tasks. The interesting part is what happens around that: who may see what, what a phone does when the connection drops, and what every error looks like.

[**task-api-mobile**](https://github.com/mandlamazone-cmd/task-api-mobile) is the Expo / React Native app that uses it.

## Run it

You need PHP 8.4+ with `pdo_sqlite`, and Composer.

```bash
git clone https://github.com/mandlamazone-cmd/laravel-task-api.git && cd laravel-task-api
composer run setup
php artisan serve
```

`setup` installs, creates a SQLite database and seeds a demo account: **demo@example.com / password**. The interactive documentation is at <http://localhost:8000/docs/api> (local environment only). Without running anything, read [docs/openapi.json](docs/openapi.json).

```bash
TOKEN=$(curl -s localhost:8000/api/v1/auth/login -H "Accept: application/json" \
  -d email=demo@example.com -d password=password -d device_name=cli | php -r 'echo json_decode(stream_get_contents(STDIN))->token;')

curl "localhost:8000/api/v1/projects/1/tasks?overdue=1&sort=-priority" \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN"
```

## How a request travels

```mermaid
flowchart LR
    A[Request] --> B[Token and rate limit]
    B --> C[Policy, in the form request]
    C --> D[Validation]
    D --> E[Controller]
    E --> F[API resource]
    C -. not a member .-> G[404]
    D -. invalid .-> H[422]
    G --> I[One error shape]
    H --> I
```

The policy runs before validation. The other way round, an outsider who sends a bad body gets a `422` for a project that exists and a `404` for one that does not, and so learns which ids are real.

## Decisions worth a look

**A hidden record and a missing record are the same answer.** Someone outside a project gets `404` with an identical body in both cases. A member who may see the project but lacks a permission gets `403` with the reason. The cost: support staff cannot tell the two apart from the response either.

**Creates can be repeated safely.** A phone that loses its signal cannot know whether its request arrived. Send an `Idempotency-Key` header with `POST /projects` or `POST /projects/{id}/tasks`, and a repeat returns the first answer with `Idempotency-Replayed: true` instead of a second record. The key is stored in the same transaction as the record, so there is no moment where only one of them exists. A repeat that arrives while the first is still running waits for it. The cost: one extra write per create, and the stored answers are kept for a day. See [`Idempotent`](app/Http/Middleware/Idempotent.php).

**Every error has the same shape.** `message` is for people, `code` is for programs and does not change, `errors` holds the messages per field.

```json
{
  "message": "The title field is required.",
  "code": "validation_failed",
  "errors": { "title": ["The title field is required."] }
}
```

Codes: `bad_request`, `unauthenticated`, `forbidden`, `not_found`, `method_not_allowed`, `conflict`, `validation_failed`, `idempotency_key_reused`, `too_many_requests`, `server_error`.

**The documentation cannot drift.** [Scramble](https://scramble.dedoc.co) reads the routes, form requests and resources. A test compares the result with the committed file and fails when someone changes the API without exporting it again.

**No webhooks.** The only client is an app that asks when it is opened. Signed deliveries with retries would be code without a user.

## Endpoints

All paths start with `/api/v1`.

| Method | Path | Notes |
| --- | --- | --- |
| `POST` | `/auth/register` | Returns a token, `201`. 20 per hour per IP address |
| `POST` | `/auth/login` | 5 per minute per account and IP address, 30 per IP address |
| `POST` | `/auth/logout` | Revokes the current token only |
| `GET` | `/me` | The signed-in user |
| `GET` `POST` | `/projects` | Projects you belong to; create one |
| `GET` `PATCH` `DELETE` | `/projects/{project}` | Change and delete: owner only |
| `GET` `POST` | `/projects/{project}/members` | Add by email: owner only |
| `DELETE` | `/projects/{project}/members/{user}` | Also unassigns their tasks in this project |
| `GET` `POST` | `/projects/{project}/tasks` | Filters below |
| `GET` `PATCH` `DELETE` | `/projects/{project}/tasks/{task}` | Delete: its creator or the project owner |

Tokens expire after 90 days (`SANCTUM_TOKEN_DAYS`). Signed-in users may send 120 requests per minute.

| Task list parameter | Values |
| --- | --- |
| `status` | `todo`, `in_progress`, `done` |
| `priority` | `low`, `medium`, `high` |
| `assignee` | `me`, `none`, or a user id |
| `overdue` | `1` for open tasks past their due date |
| `search` | Text in the title; `%` and `_` are taken literally |
| `sort` | `created_at`, `due_on`, `priority`, `title`; start with `-` for descending |
| `page`, `per_page` | `per_page` from 1 to 100, 20 by default. Projects take these two as well |

Priorities sort by weight, not by alphabet, and tasks without a due date come last.

## Tests

```bash
php artisan test
vendor/bin/pint --test
```

105 tests run on in-memory SQLite in about three seconds. They cover each endpoint, the full permission matrix of both policies, mass assignment, the rate limits and what happens to an idempotent request that fails halfway. CI runs them on PHP 8.4 and 8.5 and checks the dependencies for known vulnerabilities.

SQLite is the default. The whole suite, and bursts of eight identical creates sent at once, were also run by hand on MySQL (December 2026). PostgreSQL has not been tried.

## Limits

- Registration does not verify the email address, and there is no password reset. Add both before real use.
- Everyone in a project sees the email addresses of the other members.
- Due dates are plain dates. "Overdue" is decided in the server's time zone (UTC), not the reader's.
- `composer run setup` seeds demo data. Do not use it on a server.

## Licence

MIT, see [LICENSE](LICENSE).
