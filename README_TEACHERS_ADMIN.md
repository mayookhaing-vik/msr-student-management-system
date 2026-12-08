# Admin · Teachers module

Drop these files into the **Admin project** (same folder structure), then **delete `teachersMOK.php`**
(the sidebar already links to `teachers.php`).

| File | Purpose |
| --- | --- |
| `teachers.php` | Teacher list · "Teaching by class" boxes · all form posts (add teacher, assign, unassign, activate/deactivate, reset password) |
| `teacher-view.php` | One teacher: profile, assigned sections, classes & attendance logged (per academic year) |
| `teacher-class.php` | One logged class, read-only: who taught it + every student's Present/Absent |
| `includes/teachers_lib.php` | Module helpers (`tt_` prefix), access guard, CSRF, queries |
| `assets/css/teachers.css` | Module styles — uses ONLY the shared `style.css` variables |
| `assets/js/teachers.js` | Filters, live search, password generator |

## What it does
* **Academic years everywhere** — a year dropdown (the admin's gold `yd-select`) on every page; the `is_active` year is preselected, like the other admin pages.
* **Teacher list** — search, filter by status / type (in-house, partner) / location, sort (name, sections, classes, hours, latest class).
* **Teaching by class (boxes)** — one box per section of the year: school, in-house/partner chip, location (region + district), teacher(s), students,
  hours bar, classes, last class. Filter by type, location, teacher or *Unassigned*; sort by location, school, teacher, type, hours, latest class, students.
  Grouped under headings when sorted by location / type / school. Unassigned sections are highlighted; **+ Teacher** assigns from the box.
* **Add teacher** (name, email, password with a Generate button) · **Assign / Remove** sections · **Reset password** · **Activate / Deactivate**.
* **Attendance check** — teacher page lists every class they logged (filter by section and dates, with present / absent counts); click one to see each student's mark.

## Rules built in
* Only `admin` / `super_admin` can open the module; every POST has a CSRF token (same `$_SESSION['csrf']` as Certifications).
* Teachers are **deactivated, never deleted**. Removing an assignment that already has logged classes is **blocked** (history stays correct).
* A section may have several teachers; only active teachers can be assigned; passwords are stored with `password_hash()` (min 8 chars).
* Actions write `audit_logs`. **No schema change.** Tables: `users`, `teacher_assignments` (write) · `academic_years`, `schools`, `grade_sections`,
  `batches`, `class_sessions`, `attendance`, `students` (read).
* Locations come from `schools.state_region` / `district` / `address` (needs the v4 schema).

## Note
The admin's own sidebar is fixed-width in the shared `style.css`; the module's content (boxes, rows → cards) is responsive, but a fully
responsive sidebar would be a change to the shared file — agree it with the team first.
