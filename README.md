# MSR SMIS: Myanmar Student Readiness Program Student Management System

A web-based student management system with three portals (Admin, Teacher and UMN Partner) sharing one MySQL database. Built with plain PHP 8 (PDO), MySQL, HTML, CSS and JavaScript, and runs on XAMPP.

Developed for the Myanmar Student Readiness Program, delivered by Taxila College in partnership with the University of Minnesota.

## Features

- **One sign-in page for every role.** The user's role decides which portal opens.
- **Admin portal:** schools, sections, batches, students, teachers, users, certifications, notifications, settings.
- **Teacher portal:** academic years, my sections, class attendance logging and editing, attendance history, profile and password change, notifications.
- **UMN Partner portal:** certification and fee tracking.
- Responsive layout (laptop, tablet and phone) and English/Myanmar-friendly text support (UTF-8).

## My contribution (May Oo Khaing)

- **Teacher portal** (`teacher_portal/`): design, front end and back end, including the academic-year based workflow, location sorting and filtering, attendance logging, locked past years, and edit notes with admin notifications.
- **Admin-side Teachers module** (`teachers/`): teacher list, teacher profile view, and class record view.
- **Wireframes and prototype** for the Teacher side (Figma).

## Team

- May Oo Khaing: Admin Teacher site, Teacher portal
- Mi Chaw Su Su Thwel: Attendance Logs, Manage Users
- Eain Chan Myae Thu: Admin Dashboard, Settings
- Pyae Phyo Tun: Certificates, UMN portal
- Myat Min Hein: Schools, Students

## Project structure

| Folder | Purpose |
| --- | --- |
| `login.php`, `dashboard.php` | Shared sign-in and Admin home |
| `teacher_portal/` | Teacher portal |
| `teachers/` | Admin-side teacher management |
| `umn_portal/` | UMN Partner portal |
| `schools/`, `attendance/`, `certifications/`, `users/`, `settings/` | Admin modules |
| `includes/`, `config/`, `assets/` | Shared code, configuration and styling |
| `sql/` | Database dump (schema and sample data) |
| `docs/` | Documentation |

## How to run (XAMPP)

1. Copy this project folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in XAMPP.
3. In phpMyAdmin, create a database named `MSR` (collation `utf8mb4_unicode_ci`).
4. Import `sql/full_database_dump.sql` into the `MSR` database once.
5. If your database name or login is different, edit `config/database.php` and `teacher_portal/config/t_config.php`.
6. Open `http://localhost/<folder-name>/` in your browser.

## Demo accounts (sample data only)

Password for all demo accounts: `msr123`

| Email | Role |
| --- | --- |
| admin@msr.example | Super Admin |
| office@msr.example | Office Admin |
| khin@msr.example | Teacher |
| thura@msr.example | Teacher |
| carter@umn.example | UMN Partner |

## Notes

- All data in `sql/full_database_dump.sql` is sample data.
- Parts of the code were written with the help of an AI assistant (Claude); they were reviewed and tested by the team members who wrote them.
