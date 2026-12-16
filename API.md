# Project Management API

Base URL: `/api`. All responses are JSON.

## Running locally (Docker + PostgreSQL)

```bash
docker compose up -d pgsql        # PostgreSQL 16 on localhost:5432 (db product_management, user laravel)
php artisan migrate:fresh --seed  # schema + role/permission matrix
php artisan serve                 # http://localhost:8000
php artisan test                  # test suite (in-memory SQLite)
```

A Postman collection is at `postman/ProjectManagement.postman_collection.json`. Import it, then run Auth > Register or Login; the token and IDs are saved automatically.

## Status codes

| Code | Meaning |
|---|---|
| `200` | Success (including deletes, which return a message body) |
| `201` | Created (register, project/task/member creation) |
| `400` | Bad request — validation failures and business-rule violations, with `{"message", "errors"}` |
| `401` | Missing, invalid, or expired token |
| `403` | Authenticated but lacking the required project permission |
| `404` | Route model not found, or a task/member from another project |
| `500` | Unexpected server error |

## Authentication

Token auth with SHA-256 hashed personal access tokens.

1. Register or login to receive a token in Sanctum format: `{id}|{plain}`.
2. Send it on every request: `Authorization: Bearer {id}|{plain}`.
3. Missing/invalid token → `401 {"message": "Unauthenticated."}`. Expired token → `401 {"message": "Token expired."}`.

### POST /api/auth/register

Rate limited: 10/min.

Body:

| Field | Rules |
|---|---|
| `name` | required, string, max 255 |
| `email` | required, email, unique (stored lowercase) |
| `password` | required, min 8, `password_confirmation` must match |

`201`:

```json
{ "user": { "id": 1, "name": "A", "email": "a@x.com", "created_at": "..." }, "token": "1|plain..." }
```

### POST /api/auth/login

Rate limited: 10/min. Body: `email`, `password`. Wrong credentials → `401 {"message": "Invalid credentials."}`. `200` returns the same shape as register.

### GET /api/auth/me

Requires token. `200 {"user": {...}}`. No token → `401`.

### POST /api/auth/logout

Requires token. Revokes only the current token. `200 {"message": "Logged out."}`.

## Roles & permissions

Roles are project-scoped (`roles` table, assigned via `project_members.role_id`):

| Role | Grants |
|---|---|
| `owner` | All 12 permissions; also the only one who can update/delete projects they created |
| `manager` | All except `projects.delete`, `projects.update`, `roles.assign` |
| `member` | `projects.view`, `members.view`, `tasks.view`, `tasks.create` (+ update of own/assigned tasks) |
| `viewer` | `projects.view`, `members.view`, `tasks.view` |
| `guest` | Nothing — placed on the team (visible in the member list) but hidden from the project list and blocked everywhere (`403`) |

Every user has a unique 8-character `invite_code` (shown in `user` responses and on the Profile page). Share codes to build a team without knowing emails.

Non-members get `403 {"message": "This action is forbidden."}` on any project route.

## Projects

All routes require a token.

### GET /api/projects

List projects the user belongs to (paginated, 15/page). Each item includes `my_role`.

### POST /api/projects

Body: `name` (required, max 150), `description` (nullable). The creator is added as `owner`. → `201 {"project": {...}}`.

### GET /api/projects/{project}

Requires `projects.view`. → `200 {"project": {...}}`.

### PATCH /api/projects/{project}

Creator only (must be the user who created the project). Body: `name`, `description` (optional). → `200`. Others → `403`.

### DELETE /api/projects/{project}

Creator only. Cascades to members and tasks. → `200 {"message": "Project deleted."}`. Others → `403`.

## Project members

### GET /api/projects/{project}/members

Requires `members.view`. → `200 {"members": [{"id", "user": {"id", "name", "email"}, "role", "created_at"}]}`.

## Project invitations

Adding someone is a two-step flow: the owner or a manager **invites**, and the person **accepts** or **declines**. Nobody joins a project without accepting.

### POST /api/projects/{project}/invitations

Requires `members.invite`. Body: `role` plus exactly one of `user_id` or `invite_code`. → `201 {"invitation": {"id", "status": "pending", "role", "project", "invitee", "invited_by", "created_at"}}`.

| Case | Status |
|---|---|
| Both or neither of `user_id` / `invite_code` | `400` |
| Unknown invite code | `404` |
| Already a member, or a pending invite already exists | `400` |
| `role` is `owner` | `400` (ownership cannot be granted by invitation) |

### GET /api/projects/{project}/invitations

Requires `members.view`. Lists pending invitations for the project. → `200 {"invitations": [...]}`.

### DELETE /api/projects/{project}/invitations/{invitation}

Requires `members.invite`. Cancels a pending invitation → `200`. Non-pending → `400`.

### GET /api/invitations

Logged-in user's pending invitations (any project). → `200 {"invitations": [...]}`.

### POST /api/invitations/{invitation}/accept

Only the invitee; others → `404`. Creates the membership with the invited role → `200 {"member": {...}}`. Already handled → `400`.

### POST /api/invitations/{invitation}/decline

Only the invitee; others → `404`. → `200 {"message": "Invitation declined."}`.

## Demo accounts

`php artisan migrate:fresh --seed` creates five accounts, all with password `password123`:

| Email | Invite code | Notes |
|---|---|---|
| demo1@example.com | DEMOUSR1 | Owner of "Demo Project" |
| demo2@example.com | DEMOUSR2 | Already a member (member) |
| demo3@example.com | DEMOUSR3 | Pending invitation (manager) |
| demo4@example.com | DEMOUSR4 | Pending invitation (member) |
| demo5@example.com | DEMOUSR5 | Pending invitation (viewer) |

Log in as demo3 and call `GET /api/invitations` to see the pending invite, then accept it.

### PATCH /api/projects/{project}/members/{member}

Requires `roles.assign`. Body: `role`. The owner row cannot be changed → `400`. → `200`. Use the membership `id` from `GET members`, not the user id.

### DELETE /api/projects/{project}/members/{member}

Requires `members.remove`. The owner row cannot be removed → `400`. → `200 {"message": "Member removed."}`.

## Tasks

### GET /api/projects/{project}/tasks

Requires `tasks.view`. Paginated, 15/page. Query parameters (invalid values → `400`):

| Param | Rules |
|---|---|
| `q` | optional, 2–100 chars. Case-insensitive match on `title`, `subtitle` or `description` |
| `status` | `todo`, `in_progress`, `in_review`, `done` |
| `priority` | `low`, `medium`, `high` |
| `assignee_id` | integer, must exist |

Example: `GET /api/projects/1/tasks?q=login&status=todo&priority=high`.

### POST /api/projects/{project}/tasks

Requires `tasks.create`.

| Field | Rules |
|---|---|
| `title` | required, max 200 (the heading) |
| `subtitle` | nullable, max 255 (sub-heading) |
| `description` | nullable, long text |
| `status` | `todo`, `in_progress`, `in_review`, `done` (default `todo`) |
| `priority` | `low`, `medium`, `high` (default `medium`) |
| `estimated_hours` | nullable number, 0–10000 (time estimate) |
| `labels` | nullable array, max 10 strings of max 30 chars (e.g. `["frontend","urgent"]`) |
| `due_date` | nullable date, not in the past (the time limit) |
| `assignee_id` | nullable, must be a project member |

Every task auto-gets a per-project sequential `ticket_number` (1, 2, 3...) returned as `ticket_number` and shown as `#N` in the UI.

Assigning someone else requires `tasks.assign`, otherwise `403`. → `201 {"task": {...}}`.

### GET /api/projects/{project}/tasks/{task}

Requires `tasks.view`. Task from another project → `404`.

### PATCH /api/projects/{project}/tasks/{task}

Requires membership (`tasks.view`); the controller additionally requires the `tasks.update` permission OR that the user is the assignee/creator. Changing `assignee_id` always requires `tasks.assign`. → `200`.

### DELETE /api/projects/{project}/tasks/{task}

Requires `tasks.delete`. → `200 {"message": "Task deleted."}`.

## Users

### GET /api/users/search?q=

Requires token. `q` is 2–100 chars, matched case-insensitively against names. Returns up to 10 users as `{"users": [{"id", "name"}]}`. Emails are never returned, so use the `invite_code` or `user_id` to add members.

## Profile

Self-scoped to the authenticated user (requires token, no project permission needed). One profile per user.

| Field | Rules |
|---|---|
| `phone` | nullable, string, max 20 |
| `bio` | nullable, string, max 1000 |
| `date_of_birth` | nullable, date, before today |
| `avatar` | nullable image, jpg/jpeg/png/webp, max 2MB (stored on the `public` disk, returned as `avatar_url`; replaced file is deleted) |

### GET /api/profile

→ `200 {"profile": {"id", "phone", "bio", "date_of_birth", "avatar_url", ...}}`, or `404 {"message": "Profile not set up yet."}`.

### POST /api/profile

Create the profile. Already exists → `400`. → `201 {"profile": {...}}`.

### PATCH /api/profile

Update the profile (all fields optional). No profile yet → `404`. → `200 {"profile": {...}}`.
