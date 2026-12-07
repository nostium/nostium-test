# Nostium Reservation API

Laravel 12 API for importing and managing leisure venue reservations. The project uses SQLite and Laravel Sanctum.

## Setup

Requirements are PHP 8.2 or newer with PDO SQLite, SimpleXML, ZIP and Argon2id support, plus Composer.

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

## Import the Excel files

```sh
php artisan nostium:import /path/to/users.xlsx /path/to/activities.xlsx /path/to/reservations.xlsx
```

The command reads the first worksheet in each file and checks the headers before inserting records. It imports users and activities first. Reservations link to guests by email, activities by name, and creators by source user ID. An unresolved creator produces a warning and is stored as empty. A missing guest or activity invalidates the reservation.

Invalid rows are skipped with an Excel row number and a reason. The summary counts imported, existing and invalid rows. Repeating the same import skips existing users by email, activities by name and reservations by source ID. Activity IDs from the workbook are ignored because they are duplicated. Activity prices in the workbook are integer euro cents. The importer converts them to euros, which is the unit used by the API and browser workspace. The app records its own creation and update timestamps. Workbook audit timestamps and the updater column are omitted. Passwords must contain at least five characters including uppercase, lowercase, a number and a symbol. They are stored as Argon2id hashes.

For the supplied workbooks, the proposed capacity rule applies to historical reservations as well. Text values such as `NEE` and `NO` are normalized to false and ambiguous values such as `NULL` are rejected.

## API

Send `Accept: application/json`. For JSON bodies, add `Content-Type: application/json`. Use the token returned by login as `Authorization: Bearer <token>`. Tokens expire after 24 hours.

| Endpoint | Access | Purpose |
| --- | --- | --- |
| `POST /api/login` | Active users with valid credentials | Returns a token, the user's UUID and role |
| `GET /api/activities` | Employees | Lists activities |
| `POST /api/activities` | Employees | Creates an activity |
| `PATCH /api/activities/{uuid}` | Employees | Edits an activity. Set `active` to false to deactivate it |
| `GET /api/reservations` | Employees and guests | Lists all reservations for employees and only their own for guests |
| `POST /api/reservations` | Employees | Creates a reservation for a guest |

Log in with a JSON object containing `email` and `password` from an active, valid row in the user workbook. The list endpoints paginate up to 50 records per page and accept `?page=2`.

Activity creation accepts `name`, optional `description`, `price`, `min_people`, `max_people`, `duration_minutes` and `active`. Activity updates accept a subset of those fields.

Example request to create a reservation, with placeholder UUIDs that must be replaced with real resource UUIDs:

```json
{
  "guest_id": "80fa5062-6afc-414c-a50c-28b42cb27808",
  "activity_id": "11a26445-f71d-4c24-9291-d99792fa186b",
  "people": 4,
  "starts_at": "2027-01-15T14:00:00+01:00",
  "ends_at": "2027-01-15T15:00:00+01:00"
}
```

A guest UUID is returned at guest login and appears in employees' reservation results. All reservations share one resource. The booking transaction obtains a SQLite write lock before checking availability, so overlapping requests cannot both commit. A reservation ending at 15:00 can be followed by one starting at 15:00. New bookings require an active activity. Historical imports allow inactive activities.

Creation returns `201`. Unauthenticated requests receive `401`, insufficient permissions receive `403`, overlapping bookings receive `409`, and invalid input receives `422`.

## Quick verification

1. Run the import twice. Verify that invalid rows are reported and that the second run does not create duplicates.
2. Sign in as a guest. Verify that the reservation list only contains the UUID returned at login, and that creating a reservation returns `403`.
3. Sign in as an employee and create a reservation for a valid guest and active activity. Submit a second reservation for an overlapping interval and expect `409`. Submit an adjacent reservation and expect `201`.

## Local browser workspace

With Laravel running, open `http://127.0.0.1:8000/` and sign in using a valid imported account. The interface uses the same API as external clients and requires no separate build or frontend server.

Employees can select a guest by name when creating a reservation. The employee-only `GET /api/guests` route returns a paginated list of guest names and UUIDs. Reservation responses include the activity name for display.
