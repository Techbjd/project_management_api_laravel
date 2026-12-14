# Project Management API

Base URL: `/api`. All responses are JSON.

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

Rate limited: 10/min. Body: `email`, `password`. Wrong credentials → `400`. `200` returns the same shape as register.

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

### POST /api/projects/{project}/members

Requires `members.invite`. Body: `user_id` (required, must exist), `role` (required, must exist in `roles`). Duplicate membership → `400`. Second owner → `400`. → `201 {"member": {...}}`.

### PATCH /api/projects/{project}/members/{member}

Requires `roles.assign`. Body: `role`. The owner row cannot be changed → `400`. → `200`.

### DELETE /api/projects/{project}/members/{member}

Requires `members.remove`. The owner row cannot be removed → `400`. → `200 {"message": "Member removed."}`.

## Tasks

### GET /api/projects/{project}/tasks

Requires `tasks.view`. Filters: `?status=todo|in_progress|in_review|done`, `?assignee_id=`. Paginated, 15/page.

### POST /api/projects/{project}/tasks

Requires `tasks.create`.

| Field | Rules |
|---|---|
| `title` | required, max 200 |
| `description` | nullable |
| `status` | `todo`, `in_progress`, `in_review`, `done` (default `todo`) |
| `priority` | `low`, `medium`, `high` (default `medium`) |
| `due_date` | nullable date, not in the past |
| `assignee_id` | nullable, must be a project member |

Assigning someone else requires `tasks.assign`, otherwise `403`. → `201 {"task": {...}}`.

### GET /api/projects/{project}/tasks/{task}

Requires `tasks.view`. Task from another project → `404`.

### PATCH /api/projects/{project}/tasks/{task}

Requires membership (`tasks.view`); the controller additionally requires the `tasks.update` permission OR that the user is the assignee/creator. Changing `assignee_id` always requires `tasks.assign`. → `200`.

### DELETE /api/projects/{project}/tasks/{task}

Requires `tasks.delete`. → `200 {"message": "Task deleted."}`.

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
