# Camagru

Small web app to take photos with your webcam, add overlay images, and share them in a public gallery (likes and comments).

## Status

Base setup, authentication, and the editing page are implemented.
Public gallery, likes, comments, and comment notifications are next.

## Stack

PHP 8.3 (PDO, GD) · SQLite · Nginx · Docker Compose · Vanilla JS/CSS · Mailhog (local emails)

## Run

```powershell
Copy-Item .env.example .env
docker compose up --build -d
```

| Service          | URL                   |
| ---------------- | --------------------- |
| App              | http://localhost:8080 |
| Mailhog (emails) | http://localhost:8025 |

The database file is created automatically on container start. Emails sent by the app are caught by Mailhog and never delivered.

Stop: `docker compose down`

## Tests

Run the dependency free PHP tests inside the PHP container:

```powershell
docker compose exec php php tests/run.php
```

Tests use a temporary SQLite database and do not modify the application database.

With the app running, run the HTTP smoke tests separately:

```powershell
docker compose exec php php tests/smoke_test.php
```

Run the dependency-free JavaScript editor tests with Node.js:

```powershell
node --test tests\editing.test.js
```

## Structure

```
app/        Controllers, Models, Views, Core
public/     Web root (index.php, css, js, uploads)
tests/      Dependency free PHP tests
database/   SQLite file and schema
docker/     Nginx and PHP configuration (php.ini, msmtp, entrypoint)
```

## Roadmap - at the moment

1. Base setup ✅
2. Auth: sign up, email confirmation, login, password reset, profile ✅
3. Editing page: webcam, overlays, server-side merge, upload, deletion ✅
4. Gallery: pagination, likes, comments, email notifications
5. Security and responsive pass
