# SeatSync

**Web-Based Real-Time Library Seat Availability Monitoring and Management System with QR Code Integration**

SeatSync helps students at the CTU Daanbantayan Campus Library find an available seat, reserve it and check in at the desk. Librarians can follow occupancy across floors and review recorded visits.

## Student and librarian workflows

| Role | What the user can do |
| --- | --- |
| Student | Search the floor plan by area or seat code, reserve a seat, join the waiting list when an area is full, check in by QR or printed code, request more time and check out. |
| Librarian | Review sessions, respond to extension requests, manage seat availability and export utilization reports. Librarians with full management access can also manage accounts, floor plans, schedules and permissions. |

## Source guide

| Component | Where to start |
| --- | --- |
| Request handling | [Entry point](public/index.php), [web routes](routes/web.php) and [API controller](app-code/Controllers/ApiController.php) |
| Seat reservations and attendance | [Library service](app-code/Services/Library.php) and [availability updates](app-code/Services/Status.php) |
| Account access and library policies | [Authentication](app-code/Services/Auth.php) and [management](app-code/Services/Management.php) |
| Interface and QR scanner | [PHP pages](app-code/Pages), [workspace scripts](public/assets/javascript/workspace.js) and [styles](public/assets/styles) |
| Utilization reports | [Report service](app-code/Services/Reports.php) |
| Database access | [PDO connection](app-code/Models/Database.php) and [record queries](app-code/Models/Records.php) |

## Running the application

This source submission excludes the database schema, SQL files, student records and private environment configuration. A working installation requires a separately provisioned SeatSync database.

1. Use PHP 8.2 or a compatible PHP 8 release with DOM, mbstring, PDO and PDO MySQL. Run `composer install` from the project root.
2. Set `APP_URL`, `APP_ENV`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` and `DB_PASSWORD` privately on the server. The default timezone is Asia/Manila.
3. Point the web server at `public/`. Allow PHP to write to `storage/logs/` and `storage/tmp/`. Use HTTPS or localhost for camera access.

The browser assets and their [licenses](public/assets/vendor/licenses) are included. [CTU](https://www.ctu.edu.ph/daanbantayan-campus/) is the source of the campus seal and the [library photograph](https://www.ctu.edu.ph/2020/08/remodeled-ctu-daanbantayan-has-more-to-give/). The DOST and [STARBOOKS](https://starbooks.ph/) marks identify library resources.
