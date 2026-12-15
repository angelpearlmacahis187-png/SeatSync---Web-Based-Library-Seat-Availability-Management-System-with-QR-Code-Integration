# SeatSync

**Web-Based Real-Time Library Seat Availability Monitoring and Management System with QR Code Integration**

SeatSync helps students at the CTU Daanbantayan Campus Library find an available seat, reserve it and check in at the desk. Librarians can follow occupancy across floors and review recorded visits.

## Where to start

| Folder | What it contains |
| --- | --- |
| [frontend](frontend) | [Page templates](frontend/pages), [CSS](frontend/public/css), [JavaScript](frontend/public/js) and [images](frontend/public/images). |
| [backend](backend) | [Routes](backend/routes.php), [API requests](backend/Controllers/ApiController.php), [library rules](backend/Services), [database queries](backend/Models) and [configuration](backend/config.php). |
| [tools](tools) | Commands for [librarian setup](tools/librarian.php), [scheduled maintenance](tools/maintenance.php) and [building browser assets](tools/build-assets.ps1). |
| [storage](storage) | Empty folders for application logs and temporary report files. |

## Find a feature

| Feature | Interface | Server logic |
| --- | --- | --- |
| Student registration and sign-in | [Forms](frontend/pages/auth.php) | [Accounts and access](backend/Services/Auth.php) |
| Seat availability and reservations | [Floor plan](frontend/public/js/workspace.js#L322) | [Seat status](backend/Services/Status.php) and [reservation rules](backend/Services/Library.php#L131) |
| QR and printed-code check-in | [Scanner](frontend/public/js/workspace.js#L910) | [Seat validation](backend/Services/Library.php#L120) and [check-in](backend/Services/Library.php#L160) |
| Extensions and waiting list | [Student dashboard](frontend/public/js/workspace.js#L721) | [Session actions](backend/Services/Library.php#L227) and [queue rules](backend/Services/Library.php#L312) |
| Librarian controls | [Management screens](frontend/public/js/management.js) | [Accounts, layouts and policies](backend/Services/Management.php) |
| Utilization reports | [Report template](frontend/pages/report.php) | [Reports and exports](backend/Services/Reports.php) |

To trace a reservation, start with the seat selection in the [floor plan](frontend/public/js/workspace.js#L322). The browser sends the request to [index.php](frontend/public/index.php). The [API controller](backend/Controllers/ApiController.php) checks access and calls [Library::reserve](backend/Services/Library.php#L131) to check availability and place a hold.

## Student and librarian workflows

| Role | What the user can do |
| --- | --- |
| Student | Search the floor plan by area or seat code, reserve a seat, join the waiting list when an area is full, check in by QR or printed code, request more time and check out. |
| Librarian | Review sessions, respond to extension requests, manage seat availability and export utilization reports. Librarians with full management access can also manage accounts, floor plans, schedules and permissions. |

## Running the application

This source submission excludes the database schema, SQL files, student records and private environment configuration. A working installation requires a separately provisioned SeatSync database.

1. Use PHP 8.2 or a compatible PHP 8 release with DOM, mbstring, PDO and PDO MySQL. Run `composer install` from the project root.
2. Set `APP_URL`, `APP_ENV`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` and `DB_PASSWORD` privately on the server. The default timezone is Asia/Manila.
3. Set the web server document root to `frontend/public/`. Keep the rest of the project outside the public directory. Allow PHP to write to `storage/logs/` and `storage/tmp/`. Use HTTPS or localhost for camera access.

The browser assets and their [licenses](frontend/public/libraries/licenses) are included. [CTU](https://www.ctu.edu.ph/daanbantayan-campus/) is the source of the campus seal and the [library photograph](https://www.ctu.edu.ph/2020/08/remodeled-ctu-daanbantayan-has-more-to-give/). The DOST and [STARBOOKS](https://starbooks.ph/) marks identify library resources.
