# MSR Teacher Portal (academic-year based)

Teacher portal for the MSR SMIS. Plain PHP 8 + MySQL + HTML/CSS/JS — open the folder in VS Code, run on XAMPP.
Responsive: laptop (sidebar), tablet and phone (slide-out menu, tables turn into cards).

## Same design in every portal
`assets/css/style.css` is **the Admin panel's file, copied unchanged** (same class names: `.sidebar`, `.topbar`, `.panel`,
`.cols`, `.chip`, `.kpis`, `.hrs`, …). Bootstrap 5 is loaded first, exactly like the Admin. `assets/css/login.css` is the Admin's
login CSS block. `assets/css/teacher.css` only adds teacher-specific bits + the responsive rules and uses the shared CSS variables.
When the shared CSS changes, replace `style.css` with the team's newest copy — nothing else needs to change.

## One sign-in for every portal (new)
`signin.php` is now the **same page as the Admin's `login.php`** (same markup, same `login.css`). Any active account can use it and the
**role decides the portal**: `teacher` → `home.php` · `super_admin` / `admin` / `umn_partner` → `../msr-admin/dashboard.php`.
Both apps share one PHP session (no custom session name any more), so signing in on either page works in both; each portal's guard
sends the wrong role to its own portal (a teacher opening the Admin panel is bounced to `../msr-teacher/home.php`).
Keep the two folders side by side (`htdocs/msr-admin`, `htdocs/msr-teacher`); other names → edit `T_ADMIN_URL` in `config/t_config.php`
and `PORTAL_TEACHER_URL` in `msr-admin/config/portals.php`.

## Run it (XAMPP)
1. Use the **same `msr_admin` database**, imported from the UPDATED `msr_final_schema.sql` (v4 — has `schools.state_region` / `district`)
   and the updated `seed_sample_data.sql`. This portal adds **no SQL**.
2. Copy `msr-teacher` into `C:\xampp\htdocs\` → open `http://localhost/msr-teacher/`.
3. Different DB login? Edit the constants in `config/t_config.php`.
4. Logos: `assets/img/logo1.png`, `logo2.png`, `logo3.png`.
Sign in: `khin@msr.example` / `thura@msr.example` (teacher accounts; password = the seed's, `msr123`). Checked with `password_verify()`
against `users.password_hash`; nothing is hard-coded.

## Academic years are the spine
* **Academic Years** page = step 1 (like the Admin): every year with status (Current / Past / Planned — from *today's date*), duration and
  *my teaching* (schools · sections · students · hours taught). Click a year → My Sections of that year.
* The **academic-year switcher in the top bar** is on every page. The chosen year is remembered for the session; Dashboard, My Sections,
  Attendance History and Log a class all work inside it. Opening a section moves you into that section's year.
* First visit: the year containing today (11 Nov 2026 → 2026-2027) if you have sections there, otherwise your newest year with a notice.
* Classes can only be dated inside the section's academic year and never in the future.

## Sorting
* **Academic years:** newest first on Academic Years; every page works inside the chosen year (top-bar switcher).
* **Locations:** My Sections sorts by *Location (A–Z → school → section)* by default (or School A–Z); Attendance History can sort by *Location (A–Z)* or newest date. Both also filter by location.

## Locations
Read from the structured columns: `schools.state_region` (Yangon, Mandalay, …), `district`, `address`.
Shown as a location tag with the township/district underneath, on **My Sections, Attendance History, class view, dashboard, profile**;
filterable by location in My Sections and Attendance History. (Old rows without a region fall back to the last part of `address`.)

## Pages
| Page | File |
| --- | --- |
| Sign in / out | `signin.php`, `signout.php` |
| Dashboard (year KPIs, my sections, recent classes) | `home.php` |
| Academic Years | `academic-years.php` (+ `set-year.php`) |
| My Sections (search, location filter, hours, course window) → section | `my-sections.php` → `class-roster.php` |
| Log a class / Edit | `log-class.php` |
| Attendance History (section · location · dates) → View | `class-history.php` → `class-view.php` |
| Profile (account, my schools, change own password) | `profile.php` |
| Bell (unread, mark all read) | `notifications.php` |

## Database contract (no tables created / altered / dropped)
Read: `users`, `academic_years`, `schools`, `grades`, `section_grades`, `batches`, `grade_sections`, `teacher_assignments`,
`student_enrollments`, `students`, `notifications`.
Write: `class_sessions` + `attendance` (own classes, one transaction), `audit_logs` (insert), own `users.password_hash`,
own `notifications.read_at`.

## Log-a-class rules (team schema v3+)
One step: date + duration (30–120 min) + a Present/Absent mark for **every** student (all Present by default); a class that would pass the
section's 18 h is refused.

## Not built (needs a schema change)
"Admin approves attendance" — no approval column exists on `attendance` / `class_sessions`.


## Attendance rules: past years locked · edits need a note
* **Past academic year = read-only.** Once a year has ended (by today's date) its attendance is locked for the teacher: no Edit, no Delete,
  no new classes — View only (a "Locked" tag shows in Attendance History and on the section). Enforced on the server, not just hidden.
* **Current year can still be edited — with a note.** The Edit page has a required "Why are you editing this class?" box (10–120 characters).
  Saving with nothing changed is refused. Deleting a class (only a class that never happened) needs a note too.
* **The admin is told, without any database change:**
  `audit_logs` gets the permanent record ("Edited 12-A · Taxila (27 Jun 2025): duration 45 → 60 min; 2 marked absent. Reason: …") and every
  active admin / super admin gets a `notifications` row (type `attendance`). The class page shows its "Record history" with all notes
  (teacher side and the Admin → Teachers → class page).
* **Larger text:** every font size of the shared `style.css` is scaled ×1.15 by a generated block at the end of `teacher.css`
  (`style.css` itself is untouched). Delete that block to return to the normal size.
