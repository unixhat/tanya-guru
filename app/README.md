# TanyaGuru application

Laravel application for the TanyaGuru school learning pilot. It provides three roles:

- Admin: school users, classes, subjects, and assessment types.
- Teacher: materials, assignments, grades, student analysis, and grounded question answering.
- Student: materials, assignments, grades, personal exercises, alerts, and grounded question answering.

Production runs only through `infra/web/compose.yaml`. Tests run with `php artisan test`; the container starts by
applying migrations and idempotent demo seed data. Never commit `.env`, account passwords, uploaded files, or runtime
snapshots.
