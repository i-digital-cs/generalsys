# HR-Pro — Database Schema (MySQL 8 / MariaDB 10.6+)

- Engine: **InnoDB** · Charset: **utf8mb4 / utf8mb4_unicode_ci** (Arabic support)
- All money columns: `DECIMAL(12,2)` — never `FLOAT`
- All score columns: `DECIMAL(5,2)` (0.00–100.00)
- Every table has `created_at` / `updated_at` unless stated
- In Laravel these map 1:1 to migrations — **no table/column may exist without a migration**, and no unused tables/columns (see `AGENTS.md`)

---

## 1. users

```sql
CREATE TABLE users (
    id                      BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name_ar                 VARCHAR(150) NOT NULL,
    name_en                 VARCHAR(150) NOT NULL,
    job_title_ar            VARCHAR(150) NULL,              -- المسمى الوظيفي
    job_title_en            VARCHAR(150) NULL,
    email                   VARCHAR(190) NOT NULL UNIQUE,
    password                VARCHAR(255) NOT NULL,
    role                    ENUM('MANAGER','TEAM_LEADER','EMPLOYEE','ACCOUNTANT','ASSISTANT','DRIVER','SALES','CUSTOMER_CARE') NOT NULL DEFAULT 'EMPLOYEE',
    can_confirm_gross_loss  TINYINT(1) NOT NULL DEFAULT 0, -- capability gross.loss.confirm for SALES (Manager/Accountant always)
    currency                ENUM('EGP','AED') NOT NULL,
    language_preference     ENUM('ar','en') NOT NULL DEFAULT 'ar',
    base_salary             DECIMAL(12,2) NOT NULL DEFAULT 0,   -- Admin; online/OT derived (base÷30÷2, base÷30, base÷30÷8)
    shift_type_default      ENUM('FULL_TIME','ONLINE_HALF','ONLINE_FULL') NOT NULL DEFAULT 'FULL_TIME',
    shift_types_default     JSON NULL,                               -- profiles: {type,start,end,expected_hours} up to 3 (T-7.3 / T-7.7); expected_hours derived from start/end span
    work_start_time         TIME NULL,                          -- مواعيد العمل: حضور
    work_end_time           TIME NULL,                          -- مواعيد العمل: انصراف
    status                  ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    remember_token          VARCHAR(100) NULL,
    created_at              TIMESTAMP NULL,
    updated_at              TIMESTAMP NULL,
    INDEX idx_users_role (role),
    INDEX idx_users_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> Vacation accrual is **dynamic** (TL adds credit) — it lives in `vacation_balances`, not on `users`.
> Team membership (T-8.1): **not** a column on `users`. See §1b `employee_team_leaders` (max two `TEAM_LEADER` rows per employee, app-enforced).

## 1b. employee_team_leaders

Which team leaders an employee belongs to. One required, second optional; both equal. Permission/vacation **queue and decide** use this membership (either TL). `permissions.team_leader_id` / `vacations.team_leader_id` is a first-TL **submit snapshot** (not the notify/queue path). `decided_by` is who accepted/rejected/forced. Notify uses membership (both TLs). Evaluations keep `team_leader_id` as the evaluation owner (T-8.5). Payroll generate “by TL” uses `ledBy` membership.

```sql
CREATE TABLE employee_team_leaders (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         BIGINT UNSIGNED NOT NULL,
    team_leader_id  BIGINT UNSIGNED NOT NULL,
    assigned_by     BIGINT UNSIGNED NULL,
    created_at      TIMESTAMP NULL,
    updated_at      TIMESTAMP NULL,
    CONSTRAINT fk_etl_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_etl_tl FOREIGN KEY (team_leader_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_etl_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY uq_etl_user_tl (user_id, team_leader_id),
    INDEX idx_etl_tl (team_leader_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 2. employee_profiles

```sql
CREATE TABLE employee_profiles (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             BIGINT UNSIGNED NOT NULL UNIQUE,
    employee_code       VARCHAR(50) NOT NULL UNIQUE,
    national_id         VARCHAR(20) NULL,
    birth_date          DATE NULL,
    address             VARCHAR(255) NULL,
    phone               VARCHAR(30) NULL,
    gender              ENUM('MALE','FEMALE') NULL,
    religion            VARCHAR(50) NULL,
    marital_status      ENUM('SINGLE','MARRIED','DIVORCED','WIDOWED') NULL,
    personal_photo_path VARCHAR(255) NULL,
    created_at          TIMESTAMP NULL,
    updated_at          TIMESTAMP NULL,
    CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> `age` is **computed** from `birth_date` (accessor) — never stored.

## 3. employee_qualifications

```sql
CREATE TABLE employee_qualifications (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         BIGINT UNSIGNED NOT NULL,
    degree          VARCHAR(150) NOT NULL,
    specialization  VARCHAR(150) NULL,
    graduation_year SMALLINT UNSIGNED NULL,
    created_at      TIMESTAMP NULL,
    updated_at      TIMESTAMP NULL,
    CONSTRAINT fk_qual_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_qual_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 4. employee_documents

```sql
CREATE TABLE employee_documents (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     BIGINT UNSIGNED NOT NULL,
    type        ENUM('ID_CARD','QUALIFICATION','BIRTH_CERTIFICATE','CRIMINAL_RECORD','CONTRACT_PDF','OTHER') NOT NULL,
    file_path   VARCHAR(255) NOT NULL,
    uploaded_at TIMESTAMP NULL,
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL,
    CONSTRAINT fk_docs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_docs_user_type (user_id, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 5. emergency_contacts

```sql
CREATE TABLE emergency_contacts (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      BIGINT UNSIGNED NOT NULL,
    name         VARCHAR(150) NOT NULL,
    phone        VARCHAR(30) NOT NULL,
    relationship VARCHAR(100) NULL,
    created_at   TIMESTAMP NULL,
    updated_at   TIMESTAMP NULL,
    CONSTRAINT fk_emergency_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_emergency_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 6. contracts

```sql
CREATE TABLE contracts (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         BIGINT UNSIGNED NOT NULL,
    hire_date       DATE NOT NULL,
    contract_start  DATE NOT NULL,
    contract_end    DATE NOT NULL,
    contract_type   VARCHAR(100) NOT NULL,           -- e.g. "سنة"
    document_id     BIGINT UNSIGNED NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP NULL,
    updated_at      TIMESTAMP NULL,
    CONSTRAINT fk_contracts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_contracts_doc FOREIGN KEY (document_id) REFERENCES employee_documents(id) ON DELETE SET NULL,
    INDEX idx_contracts_user_active (user_id, is_active),
    INDEX idx_contracts_end (contract_end)           -- annual report: expiry tracking
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 7. attendance

```sql
CREATE TABLE attendance (
    id                       BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id                  BIGINT UNSIGNED NOT NULL,
    date                     DATE NOT NULL,
    shift_type               ENUM('FULL_TIME','ONLINE_HALF','ONLINE_FULL','EXTRA_SHIFT','OVERTIME') NOT NULL,
    is_friday_work           TINYINT(1) NOT NULL DEFAULT 0,   -- auto-detected
    is_day_off_work          TINYINT(1) NOT NULL DEFAULT 0,   -- vs rest_days date marks
    is_official_holiday_work TINYINT(1) NOT NULL DEFAULT 0,   -- vs official_holidays
    assigned_by_tl_id        BIGINT UNSIGNED NULL,            -- set when clocking a matching TL assignment
    clock_in                 DATETIME NULL,
    clock_in_lat             DECIMAL(10,7) NULL,              -- browser GPS (T-7.2)
    clock_in_lng             DECIMAL(10,7) NULL,
    clock_in_accuracy_m      INT UNSIGNED NULL,
    clock_in_distance_m      INT UNSIGNED NULL,               -- meters from office when configured
    clock_in_outside_geofence TINYINT(1) NOT NULL DEFAULT 0,  -- soft: punch still accepted
    clock_out                DATETIME NULL,                   -- overnight: next-day datetime, no offset hacks
    clock_out_lat            DECIMAL(10,7) NULL,
    clock_out_lng            DECIMAL(10,7) NULL,
    clock_out_accuracy_m     INT UNSIGNED NULL,
    clock_out_distance_m     INT UNSIGNED NULL,
    clock_out_outside_geofence TINYINT(1) NOT NULL DEFAULT 0,
    planned_hours            DECIMAL(4,2) NOT NULL DEFAULT 0, -- 8 / 4 / 12 / assigned hours
    actual_hours             DECIMAL(4,2) NOT NULL DEFAULT 0, -- credited hours (cap / TL override)
    raw_actual_hours         DECIMAL(6,2) NOT NULL DEFAULT 0, -- sum of segment minutes / 60
    credited_hours           DECIMAL(6,2) NULL,               -- TL/Admin manual override (NULL = auto)
    status                   ENUM('PRESENT','LATE','EARLY_LEAVE','REST_DAY','OFFICIAL_HOLIDAY',
                                  'EXCUSED_ABSENCE','UNEXCUSED_ABSENCE','VACATION') NOT NULL DEFAULT 'PRESENT',
    late_minutes             INT UNSIGNED NOT NULL DEFAULT 0,
    adjusted_late_minutes    INT UNSIGNED NULL,               -- TL/Admin override (NULL = auto from 1st segment)
    early_departure_minutes  INT UNSIGNED NOT NULL DEFAULT 0,
    recommended_overtime_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    overtime_tl_recommendation ENUM('NONE','RECOMMEND','NO_OVERTIME') NOT NULL DEFAULT 'NONE',
    overtime_tl_by           BIGINT UNSIGNED NULL,
    overtime_tl_at           TIMESTAMP NULL,
    overtime_admin_decision  ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
    overtime_admin_by        BIGINT UNSIGNED NULL,
    overtime_admin_at        TIMESTAMP NULL,
    is_auto_clock_out        TINYINT(1) NOT NULL DEFAULT 0,   -- historical scheduler close; no longer used for new rows
    force_closed_by          BIGINT UNSIGNED NULL,            -- TL/Admin/Assistant closed open punch at actual time
    force_closed_at          TIMESTAMP NULL,
    daily_report             TEXT NULL,
    team_leader_response     TEXT NULL,
    attendance_score         DECIMAL(5,2) NULL,               -- auto: min(100, actual/planned*100)
    created_at               TIMESTAMP NULL,
    updated_at               TIMESTAMP NULL,
    CONSTRAINT fk_att_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_att_tl FOREIGN KEY (assigned_by_tl_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_att_ot_tl FOREIGN KEY (overtime_tl_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_att_ot_admin FOREIGN KEY (overtime_admin_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY uq_att_user_date_shift (user_id, date, shift_type),
    INDEX idx_att_date (date),
    INDEX idx_att_user_month (user_id, date),
    INDEX idx_att_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> Overnight shifts (e.g. 10:00 → 06:00 next day): store real datetimes. The Excel "modify TIME +12:00" hack is **not** carried into the app (see `docs/PAYROLL_CALCULATION.md` §3).
>
> Unique `(user_id, date, shift_type)`: one **attendance row** per shift type per day; **multiple segments** (clock-in/out pairs) on that row (T-7.9). After clock-out the employee may clock in again on the same shift (mid-shift break); gaps between segments go to TL recommend → Admin final decision. `actual_hours` = credited (min raw, planned, + approved OT); `raw_actual_hours` = segment sum. TL/Admin may override credited hours and late minutes; TL recommends overtime → Admin approves/rejects.
>
> **GPS (T-7.2):** lat/lng/accuracy **required for FULL_TIME** clock-in/out only (browser geolocation; no manual pick). Online½ / Online full / Extra / OT do not require GPS. Soft geofence vs Admin Settings office point + radius (default 1 km): outside still accepted; flags + notify employee/TL/Admin. Auto clock-out removed — manual clock-out only. View like photos: owner · TL team · Manager.

## 7b. attendance_segments

Multiple clock-in → clock-out intervals within one shift row (T-7.9).

```sql
CREATE TABLE attendance_segments (
    id                       BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attendance_id            BIGINT UNSIGNED NOT NULL,
    sequence                 SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    clock_in                 DATETIME NOT NULL,
    clock_out                DATETIME NULL,
    clock_in_lat             DECIMAL(10,7) NULL,
    clock_in_lng             DECIMAL(10,7) NULL,
    clock_in_accuracy_m      INT UNSIGNED NULL,
    clock_in_distance_m      INT UNSIGNED NULL,
    clock_in_outside_geofence TINYINT(1) NOT NULL DEFAULT 0,
    clock_out_lat            DECIMAL(10,7) NULL,
    clock_out_lng            DECIMAL(10,7) NULL,
    clock_out_accuracy_m     INT UNSIGNED NULL,
    clock_out_distance_m     INT UNSIGNED NULL,
    clock_out_outside_geofence TINYINT(1) NOT NULL DEFAULT 0,
    created_at               TIMESTAMP NULL,
    updated_at               TIMESTAMP NULL,
    CONSTRAINT fk_att_seg_att FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
    UNIQUE KEY uq_att_seg_att_seq (attendance_id, sequence),
    INDEX idx_att_seg_att (attendance_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 7c. attendance_gaps

Unpaid gap between two segments on the same shift. TL recommends APPROVE/REJECT → Admin APPROVED/REJECTED (T-7.9).

```sql
CREATE TABLE attendance_gaps (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attendance_id     BIGINT UNSIGNED NOT NULL,
    gap_start         DATETIME NOT NULL,
    gap_end           DATETIME NOT NULL,
    minutes           INT UNSIGNED NOT NULL,
    tl_recommendation ENUM('PENDING','APPROVE','REJECT') NOT NULL DEFAULT 'PENDING',
    tl_decided_by     BIGINT UNSIGNED NULL,
    tl_decided_at     TIMESTAMP NULL,
    tl_note           VARCHAR(500) NULL,
    admin_decision    ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
    admin_decided_by  BIGINT UNSIGNED NULL,
    admin_decided_at  TIMESTAMP NULL,
    admin_note        VARCHAR(500) NULL,
    created_at        TIMESTAMP NULL,
    updated_at        TIMESTAMP NULL,
    CONSTRAINT fk_att_gap_att FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
    CONSTRAINT fk_att_gap_tl FOREIGN KEY (tl_decided_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_att_gap_admin FOREIGN KEY (admin_decided_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_att_gaps_att_admin (attendance_id, admin_decision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 7d. attendance_photos

Optional multi-image proof at clock-in and/or clock-out (T-6.6). Files on `local` disk outside web root; served via authorized route.

```sql
CREATE TABLE attendance_photos (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attendance_id   BIGINT UNSIGNED NOT NULL,
    attendance_segment_id BIGINT UNSIGNED NULL,            -- links punch photos to segment (T-7.9)
    kind            ENUM('CLOCK_IN','CLOCK_OUT','FIELD') NOT NULL,
    file_path       VARCHAR(255) NOT NULL,
    original_name   VARCHAR(255) NULL,
    description     VARCHAR(500) NULL,                   -- caption per image (required for DRIVER)
    lat             DECIMAL(10,7) NULL,                  -- mid-day FIELD GPS (T-7.10)
    lng             DECIMAL(10,7) NULL,
    accuracy_m      INT UNSIGNED NULL,
    distance_m      INT UNSIGNED NULL,
    outside_geofence TINYINT(1) NOT NULL DEFAULT 0,
    mime_type       VARCHAR(100) NULL,
    size_bytes      INT UNSIGNED NOT NULL DEFAULT 0,
    sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_at     TIMESTAMP NULL,
    created_at      TIMESTAMP NULL,
    updated_at      TIMESTAMP NULL,
    CONSTRAINT fk_att_photo_att FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
    CONSTRAINT fk_att_photo_seg FOREIGN KEY (attendance_segment_id) REFERENCES attendance_segments(id) ON DELETE SET NULL,
    INDEX idx_att_photos_att_kind (attendance_id, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> Optional on both punches; **no count limit**; each file ≤ **50MB** (jpg/jpeg/png/webp) — see `config/attendance.php` `photos.*`. Optional **description** per image (T-6.7); **required** for DRIVER. **FIELD** kind = mid-day uploads while shift is open (DRIVER only; GPS + description required). View: owner · team TL · Manager. UI: `/clock`, employee sessions, TL/Admin today board + hours day list, report review.

## 7e. attendance_daily_scores

Per-TL daily scores on an attendance row (T-8.5). Attendance % stays on `attendance`. Unique pair: one score row per TL per day.

```sql
CREATE TABLE attendance_daily_scores (
    id                      BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attendance_id           BIGINT UNSIGNED NOT NULL,
    team_leader_id          BIGINT UNSIGNED NOT NULL,         -- evaluator (TL or Manager)
    scored_by               BIGINT UNSIGNED NOT NULL,         -- actor (same as team_leader_id)
    performance_score       DECIMAL(5,2) NOT NULL,
    behavior_score          DECIMAL(5,2) NOT NULL,
    productivity_score      DECIMAL(5,2) NOT NULL,
    interest_return_score   DECIMAL(5,2) NOT NULL,            -- عائد الفائدة
    created_at              TIMESTAMP NULL,
    updated_at              TIMESTAMP NULL,
    CONSTRAINT fk_ads_att FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
    CONSTRAINT fk_ads_tl FOREIGN KEY (team_leader_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ads_scored_by FOREIGN KEY (scored_by) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uq_ads_attendance_tl (attendance_id, team_leader_id),
    INDEX idx_ads_tl (team_leader_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> Each membership TL (and Manager) saves **their** four metrics. The other TL’s scores are read-only on report review. One official daily-report reply still locks.

## 8. permissions

```sql
CREATE TABLE permissions (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             BIGINT UNSIGNED NOT NULL,
    type                ENUM('LEAVE_PERMISSION','LATE_PERMISSION','ABSENCE_PERMISSION') NOT NULL,
    request_date        DATE NOT NULL,                        -- start date (also the only date for leave/late)
    end_date            DATE NULL,                            -- ABSENCE period end (inclusive); leave/late = request_date
    from_time           TIME NOT NULL,                        -- ABSENCE uses 00:00–23:59 sentinels (UI hides times)
    to_time             TIME NOT NULL,
    reason              TEXT NULL,
    status              ENUM('PENDING','ACCEPTED','REJECTED','FORCED') NOT NULL DEFAULT 'PENDING',
    team_leader_id      BIGINT UNSIGNED NULL,                  -- first-TL snapshot at submit (queue uses membership)
    decided_by          BIGINT UNSIGNED NULL,                  -- who accepted / rejected / forced
    penalty_amount      DECIMAL(12,2) NOT NULL DEFAULT 0,
    is_double_penalty   TINYINT(1) NOT NULL DEFAULT 0,          -- TRUE when FORCED
    created_at          TIMESTAMP NULL,
    updated_at          TIMESTAMP NULL,
    CONSTRAINT fk_perm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_perm_tl FOREIGN KEY (team_leader_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_perm_decided_by FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_perm_user_date (user_id, request_date),
    INDEX idx_perm_tl_status (team_leader_id, status),
    INDEX idx_perm_decided_by (decided_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> **ABSENCE_PERMISSION (T-15.1):** period `request_date`→`end_date` (inclusive, max 31 days). Accept/Force writes `attendance.status = EXCUSED_ABSENCE` for each **working** day (rest pool / official holiday / approved vacation skipped). Reject leaves no attendance rows. TL may submit for Admin decision.

## 9. vacations

```sql
CREATE TABLE vacations (
    id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id              BIGINT UNSIGNED NOT NULL,
    type                 ENUM('ANNUAL','SICK','EMERGENCY') NOT NULL,
    start_date           DATE NOT NULL,
    end_date             DATE NOT NULL,
    days_requested       DECIMAL(4,1) NOT NULL,
    replace_rest_date    DATE NULL,              -- rest day given up (swap)
    replace_rest_day_id  BIGINT UNSIGNED NULL,  -- FK until approve (then null)
    status               ENUM('PENDING','APPROVED','REJECTED','FORCED') NOT NULL DEFAULT 'PENDING',
    -- FORCED = rejected then forced (product A): day off kept; rest day NOT consumed
    team_leader_id       BIGINT UNSIGNED NULL,                 -- first-TL snapshot at submit (queue uses membership)
    decided_by           BIGINT UNSIGNED NULL,                 -- who accepted / rejected / forced
    created_at           TIMESTAMP NULL,
    updated_at           TIMESTAMP NULL,
    CONSTRAINT fk_vac_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_vac_tl FOREIGN KEY (team_leader_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_vac_decided_by FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_vac_rest FOREIGN KEY (replace_rest_day_id) REFERENCES rest_days(id) ON DELETE SET NULL,
    INDEX idx_vac_user_status (user_id, status),
    INDEX idx_vac_dates (start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> Product (2026-09): **ANNUAL** and **SICK** = multi-day From→To; balance reserved on submit (`pending_days`), confirmed on approve (`used_days`), released on reject. **EMERGENCY** = one day + rest-day swap (no balance). On approve swap types delete rest row; annual/sick have no rest link. TL adds credit via `vacation_credit_logs`.

## 10. vacation_balances

```sql
CREATE TABLE vacation_balances (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         BIGINT UNSIGNED NOT NULL,
    year            SMALLINT UNSIGNED NOT NULL,
    accrued_days    DECIMAL(5,1) NOT NULL DEFAULT 0,  -- TL adds dynamically
    used_days       DECIMAL(5,1) NOT NULL DEFAULT 0,
    pending_days    DECIMAL(5,1) NOT NULL DEFAULT 0,
    remaining_days  DECIMAL(5,1) NOT NULL DEFAULT 0,  -- accrued - used - pending
    last_updated_by BIGINT UNSIGNED NULL,
    created_at      TIMESTAMP NULL,
    updated_at      TIMESTAMP NULL,
    CONSTRAINT fk_vb_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_vb_updater FOREIGN KEY (last_updated_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY uq_vb_user_year (user_id, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 11. vacation_credit_logs

```sql
CREATE TABLE vacation_credit_logs (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vacation_balance_id BIGINT UNSIGNED NOT NULL,
    added_by            BIGINT UNSIGNED NOT NULL,
    amount_days         DECIMAL(5,1) NOT NULL,
    reason              TEXT NULL,
    created_at          TIMESTAMP NULL,
    CONSTRAINT fk_vcl_balance FOREIGN KEY (vacation_balance_id) REFERENCES vacation_balances(id) ON DELETE CASCADE,
    CONSTRAINT fk_vcl_adder FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_vcl_balance (vacation_balance_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 12. evaluations

```sql
CREATE TABLE evaluations (
    id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id            BIGINT UNSIGNED NOT NULL,
    team_leader_id     BIGINT UNSIGNED NOT NULL,
    month              TINYINT UNSIGNED NOT NULL,
    year               SMALLINT UNSIGNED NOT NULL,
    performance_score       DECIMAL(5,2) NOT NULL DEFAULT 0,  -- avg of that TL's daily scores
    behavior_score          DECIMAL(5,2) NOT NULL DEFAULT 0,  -- avg of that TL's daily scores
    productivity_score      DECIMAL(5,2) NOT NULL DEFAULT 0,  -- avg of that TL's daily scores
    interest_return_score   DECIMAL(5,2) NOT NULL DEFAULT 0,  -- avg of that TL's daily scores
    attendance_score        DECIMAL(5,2) NOT NULL DEFAULT 0,  -- avg of daily auto (shared)
    total_score             DECIMAL(5,2) NOT NULL DEFAULT 0,  -- average of 5
    evaluation_text         TEXT NULL,                        -- monthly narrative only
    created_at         TIMESTAMP NULL,
    updated_at         TIMESTAMP NULL,
    CONSTRAINT fk_eval_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_eval_tl FOREIGN KEY (team_leader_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uq_eval_user_tl_month (user_id, team_leader_id, month, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> One row per `(employee, evaluator, month, year)`. Four % = AVG of that evaluator’s `attendance_daily_scores`; attendance % = AVG of `attendance.attendance_score`. Combined month (payslip / annual) = average of existing TL `total_score`s for that month.

## 13. penalty_rules

```sql
CREATE TABLE penalty_rules (
    id                        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name                      VARCHAR(150) NOT NULL,
    type                      ENUM('LATE_ARRIVAL','LEAVE_PERMISSION','LATE_PERMISSION',
                                   'EXCUSED_ABSENCE','UNEXCUSED_ABSENCE') NOT NULL,
    currency                  ENUM('EGP','AED') NOT NULL,
    amount_per_unit           DECIMAL(12,2) NOT NULL,
    unit                      ENUM('MINUTE','HOUR','DAY') NOT NULL,
    double_penalty_multiplier DECIMAL(4,2) NOT NULL DEFAULT 2.00,
    is_active                 TINYINT(1) NOT NULL DEFAULT 1,
    created_at                TIMESTAMP NULL,
    updated_at                TIMESTAMP NULL,
    UNIQUE KEY uq_rule_type_currency (type, currency)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 14. payroll_records

```sql
CREATE TABLE payroll_records (
    id                            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id                       BIGINT UNSIGNED NOT NULL,
    month                         TINYINT UNSIGNED NOT NULL,
    year                          SMALLINT UNSIGNED NOT NULL,
    currency                      ENUM('EGP','AED') NOT NULL,
    base_salary                   DECIMAL(12,2) NOT NULL,
    -- day/hour counts
    full_time_days                SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    online_half_days              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    online_full_days              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    rest_days                     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    extra_shift_hours             DECIMAL(6,2) NOT NULL DEFAULT 0,  -- legacy; folded into overtime_hours (same OT formula)
    overtime_hours                DECIMAL(6,2) NOT NULL DEFAULT 0,  -- EXTRA + OVERTIME shift hours + Admin-APPROVED recommended OT (minutes/60)
    overtime_multiplier           DECIMAL(5,2) NOT NULL DEFAULT 0,   -- 0 = use config/payroll.php overtime multiplier
    friday_work_days              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    day_off_work_days             SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    official_holiday_work_days    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    extra_days                    SMALLINT UNSIGNED NOT NULL DEFAULT 0,  -- Excel إضافي days (manual)
    hours_deduction               DECIMAL(6,2) NOT NULL DEFAULT 0,   -- from hour shortage (Excel: خصم ساعات hours)
    hours_deduction_amount        DECIMAL(12,2) NOT NULL DEFAULT 0,  -- money = base/(30×8)×hours
    excused_absence_days          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    unexcused_absence_days        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    late_minutes_total            INT UNSIGNED NOT NULL DEFAULT 0,
    -- earnings
    full_time_pay                 DECIMAL(12,2) NOT NULL DEFAULT 0,
    online_half_pay               DECIMAL(12,2) NOT NULL DEFAULT 0,
    online_full_pay               DECIMAL(12,2) NOT NULL DEFAULT 0,
    overtime_pay                  DECIMAL(12,2) NOT NULL DEFAULT 0,
    friday_bonus                  DECIMAL(12,2) NOT NULL DEFAULT 0,
    day_off_bonus                 DECIMAL(12,2) NOT NULL DEFAULT 0,
    rest_day_pay                  DECIMAL(12,2) NOT NULL DEFAULT 0,  -- legal rest days not worked × daily rate
    official_holiday_bonus        DECIMAL(12,2) NOT NULL DEFAULT 0,
    extra_pay                     DECIMAL(12,2) NOT NULL DEFAULT 0,  -- Excel إضافي amount (manual / days×rate)
    -- deductions
    late_penalty                  DECIMAL(12,2) NOT NULL DEFAULT 0,
    leave_permission_penalty      DECIMAL(12,2) NOT NULL DEFAULT 0,
    late_permission_penalty       DECIMAL(12,2) NOT NULL DEFAULT 0,
    excused_absence_penalty       DECIMAL(12,2) NOT NULL DEFAULT 0,
    unexcused_absence_penalty     DECIMAL(12,2) NOT NULL DEFAULT 0,
    forced_penalty_surcharge      DECIMAL(12,2) NOT NULL DEFAULT 0,
    advance_deductions            DECIMAL(12,2) NOT NULL DEFAULT 0,
    -- totals
    gross_pay                     DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_deductions              DECIMAL(12,2) NOT NULL DEFAULT 0,
    net_pay                       DECIMAL(12,2) NOT NULL DEFAULT 0,
    status                        ENUM('DRAFT','APPROVED','PAID') NOT NULL DEFAULT 'DRAFT',
    created_by                    BIGINT UNSIGNED NOT NULL,          -- Admin only
    created_at                    TIMESTAMP NULL,
    updated_at                    TIMESTAMP NULL,
    CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_pay_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uq_pay_user_month (user_id, month, year),
    INDEX idx_pay_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### payroll_status_audits

Additive audit trail for payroll status transitions (e.g. Artisan `payroll:revert-approved-to-draft`).

```sql
CREATE TABLE payroll_status_audits (
    id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payroll_record_id  BIGINT UNSIGNED NOT NULL,
    user_id            BIGINT UNSIGNED NOT NULL,
    actor_id           BIGINT UNSIGNED NULL,
    from_status        VARCHAR(16) NOT NULL,
    to_status          VARCHAR(16) NOT NULL,
    action             VARCHAR(64) NOT NULL,
    reason             VARCHAR(500) NULL,
    meta_json          JSON NULL,
    recorded_at        TIMESTAMP NOT NULL,
    created_at         TIMESTAMP NULL,
    updated_at         TIMESTAMP NULL,
    CONSTRAINT fk_pay_status_audit_payroll FOREIGN KEY (payroll_record_id) REFERENCES payroll_records(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pay_status_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pay_status_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_pay_status_audit_payroll (payroll_record_id, recorded_at),
    INDEX idx_pay_status_audit_user (user_id, recorded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Migration: `2026_11_09_150000_create_payroll_status_audits_table.php`.

## 15. payroll_adjustments

Manual lines on a payslip — Excel rows 43–49: عمولة القسم / عمولة مبيعات / عمولة ارباح / مكافآت / سلفة.

```sql
CREATE TABLE payroll_adjustments (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payroll_record_id BIGINT UNSIGNED NOT NULL,
    type              ENUM('DEPARTMENT_COMMISSION','SALES_COMMISSION','PROFIT_COMMISSION',
                           'BONUS','ADVANCE','OTHER_DEDUCTION') NOT NULL,
    amount            DECIMAL(12,2) NOT NULL,
    note              VARCHAR(255) NULL,
    created_by        BIGINT UNSIGNED NOT NULL,
    created_at        TIMESTAMP NULL,
    updated_at        TIMESTAMP NULL,
    CONSTRAINT fk_adj_payroll FOREIGN KEY (payroll_record_id) REFERENCES payroll_records(id) ON DELETE CASCADE,
    CONSTRAINT fk_adj_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_adj_payroll (payroll_record_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 16. advances

```sql
CREATE TABLE advances (
    id                       BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id                  BIGINT UNSIGNED NOT NULL,
    amount                   DECIMAL(12,2) NOT NULL,
    date_given               DATE NOT NULL,
    deduction_amount_monthly DECIMAL(12,2) NOT NULL,
    remaining_amount         DECIMAL(12,2) NOT NULL,
    status                   ENUM('ACTIVE','FULLY_DEDUCTED') NOT NULL DEFAULT 'ACTIVE',
    created_at               TIMESTAMP NULL,
    updated_at               TIMESTAMP NULL,
    CONSTRAINT fk_adv_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_adv_user_status (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 17. shift_assignments

Daily roster / rotation + premium shifts. TL assigns FT/Online as well as EXTRA/OT.

```sql
CREATE TABLE shift_assignments (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             BIGINT UNSIGNED NOT NULL,
    assigned_by_tl_id   BIGINT UNSIGNED NOT NULL,
    date                DATE NOT NULL,
    shift_type          ENUM('FULL_TIME','ONLINE_HALF','ONLINE_FULL','EXTRA_SHIFT','OVERTIME') NOT NULL,
    expected_start_time TIME NOT NULL,
    expected_end_time   TIME NOT NULL,
    expected_hours      DECIMAL(4,2) NOT NULL,
    multiplier          DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    notes               TEXT NULL,
    status              ENUM('SCHEDULED','COMPLETED','CANCELLED') NOT NULL DEFAULT 'SCHEDULED',
    created_at          TIMESTAMP NULL,
    updated_at          TIMESTAMP NULL,
    CONSTRAINT fk_sa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sa_tl FOREIGN KEY (assigned_by_tl_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_sa_user_date (user_id, date),
    INDEX idx_sa_tl (assigned_by_tl_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> Clock rules: preferred = today’s SCHEDULED assignment if any (still available); else `users.shift_type_default` or employee choice among remaining FT/Online types. EXTRA/OT still require assignment. Employee may switch FT↔Online even when a base shift was assigned. App rejects a second SCHEDULED row for the same `user_id + date + shift_type`. Cancel = status `CANCELLED`. Completing a matching clock-out may mark the assignment `COMPLETED`.
>
> Web UI (shipped T-2.14): `GET/POST /team-leader/shifts`, `POST /team-leader/shifts/{id}/cancel` — TL team-scoped; Manager all employees. Service: `ShiftAssignmentService`.

## 18. official_holidays

```sql
CREATE TABLE official_holidays (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    date       DATE NOT NULL UNIQUE,
    name_ar    VARCHAR(150) NOT NULL,
    name_en    VARCHAR(150) NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 19. settings

Small key/value store backing Admin global settings (language/currency defaults, office geofence, **login-as-user**).

Known keys (no extra columns): `default_language`, `default_currency`, `office_latitude`, `office_longitude`, `office_radius_meters`, `impersonation_enabled` (`1`/`0`, default off; enabling requires `.env` `IMPERSONATION_ENABLE_OTP`, not the normal Settings form).

Payroll pay multipliers are **not** stored here — defaults live in `config/payroll.php`; per-employee overtime multiplier / extra pay are edited on each payroll draft.

```sql
CREATE TABLE settings (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `key`      VARCHAR(100) NOT NULL UNIQUE,
    value      TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 20. Rest days (date-based)

Per-employee rest dates (monthly quota marked per date — not weekly weekdays).
`users.rest_weekdays` removed (2026-08-03).

```sql
CREATE TABLE rest_days (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     BIGINT UNSIGNED NOT NULL,
    date        DATE NOT NULL,
    created_by  BIGINT UNSIGNED NULL,
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL,
    CONSTRAINT fk_rd_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_rd_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY uq_rd_user_date (user_id, date),
    INDEX idx_rd_user_date (user_id, date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> `attendance.is_day_off_work` is true when a `rest_days` row exists for the clock-in date.
> Working a rest day earns the §1.2 multipliers (FT = 2×, Online = 1.5×).
> Admin/TL add dates; vacation/emergency **swaps** one rest date for the day off.

---

## Entity Relationship Overview

```
users ─┬─ employee_profiles (1:1)
       ├─ employee_qualifications (1:N)
       ├─ employee_documents (1:N) ── contracts (N:1 via document_id)
       ├─ emergency_contacts (1:N)
       ├─ contracts (1:N)
       ├─ rest_days (1:N, date-based)
       ├─ employee_team_leaders (N:M, max 2 TLs per employee)
       ├─ attendance (1:N) ── daily TL scores · attendance_photos (1:N)
       ├─ permissions (1:N)
       ├─ vacations (1:N)
       ├─ vacation_balances (1:N) ── vacation_credit_logs (1:N)
       ├─ evaluations (1:N per month)
       ├─ payroll_records (1:N per month) ── payroll_adjustments (1:N)
       ├─ advances (1:N)
       └─ shift_assignments (1:N)
official_holidays (standalone, referenced by attendance logic)
penalty_rules (standalone config, referenced by payroll engine)
settings (standalone key/value, backs Admin global settings)
valuation_assignments / valuation_sheets (Service + Product daily valuation; T-9.4)
gross_* (Mohra Gross MVP — T-10.x; see §22)
```

## 21. Valuation (Service / Product)

Admin assigns any active user to `service`, `product`, or both. Each assignee fills **their own** sheet **per day**. Filler + Manager may view; money figures are on the filler’s own sheet.

```sql
CREATE TABLE valuation_assignments (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      BIGINT UNSIGNED NOT NULL,
    assigned_by  BIGINT UNSIGNED NULL,
    module       VARCHAR(20) NOT NULL, -- service | product
    created_at   TIMESTAMP NULL,
    updated_at   TIMESTAMP NULL,
    UNIQUE KEY uq_val_asg_user_module (user_id, module),
    INDEX idx_val_asg_module (module)
);

-- Mohra sidebar pages per non-Manager user (Manager always has all). See config/gross_pages.php.
CREATE TABLE gross_user_pages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    page_key VARCHAR(32) NOT NULL, -- items|categories|attributes|stock|suppliers|purchases|customers|sales|sales_stats|shipping|treasury|expense_types|receipt_purposes
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_user_page (user_id, page_key),
    INDEX idx_gross_user_page_key (page_key),
    CONSTRAINT fk_gross_user_page_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE valuation_sheets (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    BIGINT UNSIGNED NOT NULL,
    module     VARCHAR(20) NOT NULL,
    date       DATE NOT NULL,
    status     VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
    input      JSON NOT NULL,  -- typed Excel fields (scores 0–1, targets, notes)
    result     JSON NOT NULL,  -- calculator output (ratios, kpi/cashflow labels, stars)
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_val_sheet (user_id, module, date),
    INDEX idx_val_sheet_module_date (module, date)
);
```

Result formulas match `docs/Valuation 07-2026.xlsx`: sales `AVERAGE` of six channels; count/amount totals and ratios; KPI `IF` bands خسائر/مقبول/مكسب/فوق المتوقع; cash-flow سالب/موجب/نقطة أمان; earnings high/low vs cash-flow base.

## 22. Mohra Gross (Product only — Phase 10)

Rules: `docs/GROSS_MODULE.md`. Base stock unit = **PIECE**. Money = `DECIMAL(12,2)`.

```sql
CREATE TABLE gross_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id BIGINT UNSIGNED NULL,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_cat_parent (parent_id),
    CONSTRAINT fk_gross_cat_parent FOREIGN KEY (parent_id) REFERENCES gross_categories(id) ON DELETE SET NULL
);

CREATE TABLE gross_item_attributes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('COLOR','SIZE','MODEL') NOT NULL,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_attr_kind_en (kind, name_en),
    INDEX idx_gross_attr_kind (kind)
);

CREATE TABLE gross_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(64) NOT NULL,
    name VARCHAR(191) NOT NULL,
    color_id BIGINT UNSIGNED NULL,
    size_id BIGINT UNSIGNED NULL,
    model_id BIGINT UNSIGNED NULL,
    color VARCHAR(64) NULL, -- denormalized label from attribute (invoice snapshots)
    size VARCHAR(64) NULL,
    model VARCHAR(64) NULL,
    description TEXT NULL,
    category_id BIGINT UNSIGNED NULL,
    subcategory_id BIGINT UNSIGNED NULL,
    pieces_per_carton INT UNSIGNED NOT NULL DEFAULT 1,
    reorder_level INT UNSIGNED NOT NULL DEFAULT 5, -- pieces
    default_sale_price DECIMAL(12,2) NULL,
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_item_code (code),
    INDEX idx_gross_item_status (status),
    INDEX idx_gross_item_color (color_id),
    INDEX idx_gross_item_size (size_id),
    INDEX idx_gross_item_model (model_id),
    CONSTRAINT fk_gross_item_cat FOREIGN KEY (category_id) REFERENCES gross_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_item_sub FOREIGN KEY (subcategory_id) REFERENCES gross_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_item_color FOREIGN KEY (color_id) REFERENCES gross_item_attributes(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_item_size FOREIGN KEY (size_id) REFERENCES gross_item_attributes(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_item_model FOREIGN KEY (model_id) REFERENCES gross_item_attributes(id) ON DELETE SET NULL
);

CREATE TABLE gross_item_images (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_id BIGINT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL, -- local disk, outside public/
    original_name VARCHAR(255) NULL,
    mime_type VARCHAR(64) NULL,
    size_bytes INT UNSIGNED NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_item_images_item_sort (item_id, sort_order),
    CONSTRAINT fk_gross_item_img_item FOREIGN KEY (item_id) REFERENCES gross_items(id) ON DELETE CASCADE
);

CREATE TABLE gross_stock_balances (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_id BIGINT UNSIGNED NOT NULL,
    qty_on_hand_pieces INT NOT NULL DEFAULT 0,
    qty_with_courier_pieces INT NOT NULL DEFAULT 0,
    qty_lost_pieces INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_bal_item (item_id),
    CONSTRAINT fk_gross_bal_item FOREIGN KEY (item_id) REFERENCES gross_items(id) ON DELETE CASCADE
);

CREATE TABLE gross_stock_movements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_id BIGINT UNSIGNED NOT NULL,
    type VARCHAR(32) NOT NULL, -- ADJUSTMENT_IN|ADJUSTMENT_OUT|SALE_OUT|SALE_RETURN|SALE_RETURN_CLIENT|SALE_DELIVERED|REFUSE_RETURN|LOSS_CONFIRM|CANCEL_RESTORE|PURCHASE_IN|PURCHASE_RETURN
    qty INT UNSIGNED NOT NULL,
    unit ENUM('PIECE','CARTON') NOT NULL,
    conversion_factor INT UNSIGNED NOT NULL,
    qty_pieces INT UNSIGNED NOT NULL,
    ref_type VARCHAR(64) NULL,
    ref_id BIGINT UNSIGNED NULL,
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_mov_item (item_id, created_at),
    INDEX idx_gross_mov_ref (ref_type, ref_id),
    CONSTRAINT fk_gross_mov_item FOREIGN KEY (item_id) REFERENCES gross_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_gross_mov_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE gross_shipping_companies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(191) NOT NULL,
    phone VARCHAR(40) NULL,
    address TEXT NULL,
    notes TEXT NULL,
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

CREATE TABLE gross_customers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(191) NOT NULL,
    phone VARCHAR(40) NOT NULL,
    address TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_cust_phone (phone),
    INDEX idx_gross_cust_name (name)
);

-- Phase 11 start (T-11.1). Purchases/treasury tables added with later T-11.x migrations.
CREATE TABLE gross_suppliers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(191) NOT NULL,
    phone VARCHAR(40) NOT NULL,
    address TEXT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_supp_phone (phone),
    INDEX idx_gross_supp_name (name)
);

CREATE TABLE gross_purchase_invoice_sequences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    year_month CHAR(6) NOT NULL, -- YYYYMM
    last_number INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_gross_pur_inv_seq (year_month)
);

CREATE TABLE gross_purchase_invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(32) NOT NULL,
    supplier_id BIGINT UNSIGNED NULL,
    supplier_name VARCHAR(191) NOT NULL,
    supplier_phone VARCHAR(40) NOT NULL,
    supplier_address TEXT NULL,
    currency ENUM('EGP','AED') NOT NULL,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    total DECIMAL(12,2) NOT NULL DEFAULT 0,
    status ENUM('DRAFT','CONFIRMED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
    notes TEXT NULL,
    confirmed_at TIMESTAMP NULL,
    cancelled_at TIMESTAMP NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_pur_inv_number (invoice_number),
    INDEX idx_gross_pur_inv_status (status),
    INDEX idx_gross_pur_inv_supplier (supplier_id),
    CONSTRAINT fk_gross_pur_inv_supp FOREIGN KEY (supplier_id) REFERENCES gross_suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_pur_inv_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE gross_purchase_invoice_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purchase_invoice_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NULL,
    item_code_snapshot VARCHAR(64) NOT NULL,
    item_name_snapshot VARCHAR(191) NOT NULL,
    color_snapshot VARCHAR(120) NULL,
    size_snapshot VARCHAR(120) NULL,
    model_snapshot VARCHAR(120) NULL,
    qty INT UNSIGNED NOT NULL,
    unit ENUM('PIECE','CARTON') NOT NULL DEFAULT 'PIECE',
    conversion_factor_snapshot INT UNSIGNED NOT NULL,
    qty_pieces INT UNSIGNED NOT NULL,
    qty_returned_pieces INT UNSIGNED NOT NULL DEFAULT 0,
    buy_price DECIMAL(12,2) NOT NULL,
    sale_price DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    line_total DECIMAL(12,2) NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_pur_line_inv (purchase_invoice_id),
    CONSTRAINT fk_gross_pur_line_inv FOREIGN KEY (purchase_invoice_id) REFERENCES gross_purchase_invoices(id) ON DELETE CASCADE,
    CONSTRAINT fk_gross_pur_line_item FOREIGN KEY (item_id) REFERENCES gross_items(id) ON DELETE SET NULL
);

CREATE TABLE gross_purchase_return_sequences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    year_month CHAR(6) NOT NULL,
    last_number INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_gross_pur_ret_seq (year_month)
);

CREATE TABLE gross_purchase_returns (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    return_number VARCHAR(32) NOT NULL,
    purchase_invoice_id BIGINT UNSIGNED NOT NULL,
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_pur_ret_number (return_number),
    INDEX idx_gross_pur_ret_inv (purchase_invoice_id),
    CONSTRAINT fk_gross_pur_ret_inv FOREIGN KEY (purchase_invoice_id) REFERENCES gross_purchase_invoices(id) ON DELETE CASCADE,
    CONSTRAINT fk_gross_pur_ret_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE gross_purchase_return_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purchase_return_id BIGINT UNSIGNED NOT NULL,
    purchase_invoice_line_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NULL,
    qty INT UNSIGNED NOT NULL,
    unit ENUM('PIECE','CARTON') NOT NULL DEFAULT 'PIECE',
    conversion_factor INT UNSIGNED NOT NULL,
    qty_pieces INT UNSIGNED NOT NULL,
    buy_price DECIMAL(12,2) NOT NULL,
    line_total DECIMAL(12,2) NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_pur_ret_line_ret (purchase_return_id),
    INDEX idx_gross_pur_ret_line_src (purchase_invoice_line_id),
    CONSTRAINT fk_gross_pur_ret_line_ret FOREIGN KEY (purchase_return_id) REFERENCES gross_purchase_returns(id) ON DELETE CASCADE,
    CONSTRAINT fk_gross_pur_ret_line_src FOREIGN KEY (purchase_invoice_line_id) REFERENCES gross_purchase_invoice_lines(id) ON DELETE CASCADE,
    CONSTRAINT fk_gross_pur_ret_line_item FOREIGN KEY (item_id) REFERENCES gross_items(id) ON DELETE SET NULL
);

CREATE TABLE gross_treasury_accounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('CASH','BANK') NOT NULL,
    name VARCHAR(191) NOT NULL,
    currency ENUM('EGP','AED') NOT NULL DEFAULT 'EGP',
    opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_treas_kind_cur (kind, currency)
);

CREATE TABLE gross_treasury_voucher_sequences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    year_month CHAR(6) NOT NULL,
    kind ENUM('PAYMENT','RECEIPT') NOT NULL,
    last_number INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_gross_treas_voucher_seq (year_month, kind)
);

CREATE TABLE gross_expense_types (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_expense_type_en (name_en)
);

CREATE TABLE gross_receipt_purposes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_receipt_purpose_en (name_en)
);

CREATE TABLE gross_treasury_vouchers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    voucher_number VARCHAR(32) NOT NULL,
    type ENUM('PAYMENT','RECEIPT') NOT NULL,
    purpose ENUM('SUPPLIER','EXPENSE','COURIER_COD','OTHER') NOT NULL DEFAULT 'SUPPLIER',
    account_id BIGINT UNSIGNED NOT NULL,
    supplier_id BIGINT UNSIGNED NULL,
    expense_type_id BIGINT UNSIGNED NULL,
    receipt_purpose_id BIGINT UNSIGNED NULL,   -- required for new purpose=OTHER (T-15.2); legacy OTHER may be null
    sales_invoice_id BIGINT UNSIGNED NULL,
    shipping_company_id BIGINT UNSIGNED NULL,
    currency ENUM('EGP','AED') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    voucher_date DATE NOT NULL,
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_treas_voucher_number (voucher_number),
    UNIQUE KEY uq_gross_treas_courier_cod_invoice (sales_invoice_id),
    INDEX idx_gross_treas_voucher_type_date (type, voucher_date),
    INDEX idx_gross_treas_voucher_supplier (supplier_id),
    INDEX idx_gross_treas_voucher_purpose (purpose),
    INDEX idx_gross_treas_voucher_receipt_purpose (receipt_purpose_id),
    INDEX idx_gross_treas_courier_cod_ship (shipping_company_id),
    CONSTRAINT fk_gross_treas_voucher_account FOREIGN KEY (account_id) REFERENCES gross_treasury_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gross_treas_voucher_supplier FOREIGN KEY (supplier_id) REFERENCES gross_suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_treas_voucher_expense FOREIGN KEY (expense_type_id) REFERENCES gross_expense_types(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_treas_voucher_receipt_purpose FOREIGN KEY (receipt_purpose_id) REFERENCES gross_receipt_purposes(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_treas_voucher_invoice FOREIGN KEY (sales_invoice_id) REFERENCES gross_sales_invoices(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_treas_voucher_ship FOREIGN KEY (shipping_company_id) REFERENCES gross_shipping_companies(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_treas_voucher_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE gross_treasury_voucher_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    voucher_id BIGINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_treas_att_voucher (voucher_id),
    CONSTRAINT fk_gross_treas_att_voucher FOREIGN KEY (voucher_id) REFERENCES gross_treasury_vouchers(id) ON DELETE CASCADE,
    CONSTRAINT fk_gross_treas_att_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE gross_invoice_sequences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    year_month CHAR(6) NOT NULL, -- YYYYMM
    last_number INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_gross_inv_seq (year_month)
);

CREATE TABLE gross_sales_invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(32) NOT NULL,
    customer_id BIGINT UNSIGNED NULL,
    customer_name VARCHAR(191) NOT NULL,
    customer_phone VARCHAR(40) NOT NULL,
    customer_address TEXT NULL,
    sales_user_id BIGINT UNSIGNED NULL,
    shipping_company_id BIGINT UNSIGNED NULL,
    shipping_company_name VARCHAR(191) NULL,
    currency ENUM('EGP','AED') NOT NULL,
    shipping_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
    shipping_fee_status ENUM('NONE','PENDING','LOST','SETTLED','COLLECTED') NOT NULL DEFAULT 'NONE',
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    total DECIMAL(12,2) NOT NULL DEFAULT 0,
    returned_merchandise DECIMAL(12,2) NOT NULL DEFAULT 0,
    net_subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    net_discount DECIMAL(12,2) NOT NULL DEFAULT 0,
    net_total DECIMAL(12,2) NOT NULL DEFAULT 0,
    status ENUM('DRAFT','CONFIRMED','DELIVERED','REFUSED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
    notes TEXT NULL,
    refused_at TIMESTAMP NULL,
    refused_by BIGINT UNSIGNED NULL,
    refuse_reason TEXT NULL,
    confirmed_at TIMESTAMP NULL,
    cancelled_at TIMESTAMP NULL,
    fulfillment_status VARCHAR(32) NULL COMMENT 'PREPARING|READY_WAREHOUSE|WITH_COURIER',
    packing_image_path VARCHAR(255) NULL,
    packing_image_original_name VARCHAR(191) NULL,
    packing_image_mime VARCHAR(64) NULL,
    packing_image_size_bytes INT UNSIGNED NULL,
    packing_uploaded_at TIMESTAMP NULL,
    packing_uploaded_by BIGINT UNSIGNED NULL,
    shipping_fee_collected_at TIMESTAMP NULL,
    shipping_fee_collected_by BIGINT UNSIGNED NULL,
    cod_collection_status ENUM('NONE','PENDING','COLLECTED','LOST') NOT NULL DEFAULT 'NONE',
    cod_collected_amount DECIMAL(12,2) NULL,
    cod_collected_at TIMESTAMP NULL,
    cod_collected_by BIGINT UNSIGNED NULL,
    delivered_at TIMESTAMP NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gross_inv_number (invoice_number),
    INDEX idx_gross_inv_status (status),
    INDEX idx_gross_inv_fulfillment (fulfillment_status),
    INDEX idx_gross_inv_created (created_at),
    CONSTRAINT fk_gross_inv_cust FOREIGN KEY (customer_id) REFERENCES gross_customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_inv_sales FOREIGN KEY (sales_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_inv_ship FOREIGN KEY (shipping_company_id) REFERENCES gross_shipping_companies(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_inv_refused_by FOREIGN KEY (refused_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_inv_packing_by FOREIGN KEY (packing_uploaded_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_gross_inv_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE gross_sales_invoice_media (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sales_invoice_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(120) NULL,
    description TEXT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_sales_media_invoice (sales_invoice_id),
    CONSTRAINT fk_gross_sales_media_invoice FOREIGN KEY (sales_invoice_id) REFERENCES gross_sales_invoices(id) ON DELETE CASCADE,
    CONSTRAINT fk_gross_sales_media_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE gross_sales_invoice_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sales_invoice_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NULL,
    item_code_snapshot VARCHAR(64) NOT NULL,
    item_name_snapshot VARCHAR(191) NOT NULL,
    color_snapshot VARCHAR(64) NULL,
    size_snapshot VARCHAR(64) NULL,
    model_snapshot VARCHAR(64) NULL,
    qty INT UNSIGNED NOT NULL,
    unit ENUM('PIECE','CARTON') NOT NULL,
    conversion_factor_snapshot INT UNSIGNED NOT NULL,
    qty_pieces INT UNSIGNED NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    line_total DECIMAL(12,2) NOT NULL,
    returned_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    lost_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    net_line_total DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_line_inv (sales_invoice_id),
    CONSTRAINT fk_gross_line_inv FOREIGN KEY (sales_invoice_id) REFERENCES gross_sales_invoices(id) ON DELETE CASCADE,
    CONSTRAINT fk_gross_line_item FOREIGN KEY (item_id) REFERENCES gross_items(id) ON DELETE SET NULL
);

CREATE TABLE gross_shipment_allocations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sales_invoice_line_id BIGINT UNSIGNED NOT NULL,
    shipping_company_id BIGINT UNSIGNED NULL,
    conversion_factor_snapshot INT UNSIGNED NOT NULL,
    qty_shipped_pieces INT UNSIGNED NOT NULL,
    qty_delivered_pieces INT UNSIGNED NOT NULL DEFAULT 0,
    qty_returned_pieces INT UNSIGNED NOT NULL DEFAULT 0,
    qty_returned_received_pieces INT UNSIGNED NOT NULL DEFAULT 0,
    qty_with_courier_pieces INT UNSIGNED NOT NULL,
    qty_lost_pieces INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gross_alloc_line (sales_invoice_line_id),
    CONSTRAINT fk_gross_alloc_line FOREIGN KEY (sales_invoice_line_id) REFERENCES gross_sales_invoice_lines(id) ON DELETE CASCADE,
    CONSTRAINT fk_gross_alloc_ship FOREIGN KEY (shipping_company_id) REFERENCES gross_shipping_companies(id) ON DELETE SET NULL
);
```

## 22b. Laravel database notifications (shared layout)

Standard Laravel `notifications` table (UUID primary key, morph `notifiable`, JSON `data`, nullable `read_at`).

```sql
-- morphs('notifiable') creates:
INDEX notifications_notifiable_type_notifiable_id_index (notifiable_type, notifiable_id)

-- P1 2026_11_23_165000 — navbar unreadNotifications()->count() (read_at IS NULL):
INDEX notifications_notifiable_unread_index (notifiable_type, notifiable_id, read_at)
```

Navbar (every authenticated page) runs unread `COUNT` + latest 5 by `created_at DESC`. Do not prune notification rows without a separate owner-approved task.

## Indexing & Performance Rules (Hostinger shared hosting)

- Every FK is indexed (shown above); monthly reporting queries hit `idx_att_user_month` and `uq_pay_user_month`.
- No full-text search, no JSON columns — keep rows small and queries index-only where possible.
- All list endpoints must paginate (max 50/page) — never `SELECT *` unbounded.
- Payroll generation reads attendance **once per employee per month** (aggregate query), never row-by-row in PHP loops.

## 23. Product calculated expenses (Mohra only)

**Single source of truth with Gross treasury:** categories = `gross_expense_types`; actual spend = `gross_treasury_vouchers` where `type=PAYMENT` and `purpose=EXPENSE`. Monthly **expected** budgets only live in `product_expense_month_budgets`.

Formula: `remaining = expected − SUM(expense vouchers for type in calendar month)`.

```sql
-- extends gross_expense_types: sort_order, supports_rent_period (Rent=true); seed includes Petrol

CREATE TABLE product_expense_month_budgets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expense_type_id BIGINT UNSIGNED NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    month TINYINT UNSIGNED NOT NULL,
    expected_amount DECIMAL(12,2) NOT NULL,
    currency ENUM('EGP','AED') NOT NULL DEFAULT 'EGP',
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_prod_exp_budget_type (expense_type_id, year, month),
    INDEX idx_prod_exp_budget_ym (year, month),
    CONSTRAINT fk_prod_exp_budget_type FOREIGN KEY (expense_type_id) REFERENCES gross_expense_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_prod_exp_budget_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);
```

Adding spend from Product expense detail posts the same إذن صرف as `/product/gross/treasury/create?type=PAYMENT&purpose=EXPENSE`. Manager/Accountant write; Product access view. Does **not** feed valuation Gross tiles.

---

## 24. General House catalog (Service module — Phase GH-1)

Independent `gh_*` domain under **General house** (`service`). Does **not** reuse `gross_*` tables. Currency at launch: **AED**. Prices are tax-exclusive; tax classification is metadata only until the invoice engine (Phase 5).

```sql
CREATE TABLE gh_service_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    description_ar VARCHAR(500) NULL,
    description_en VARCHAR(500) NULL,
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_cat_status_sort (status, sort_order)
);

CREATE TABLE gh_treatments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_treat_status_sort (status, sort_order)
);

-- Many-to-many: which treatments (services) may be offered under a service category.
-- Empty until owner-approved mappings. Product offerings remain product × treatment;
-- sellable selection must also satisfy this pivot for the product's category.
CREATE TABLE gh_category_treatment (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    treatment_id BIGINT UNSIGNED NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_category_treatment (category_id, treatment_id),
    INDEX idx_gh_cat_treat_treatment (treatment_id, category_id),
    CONSTRAINT fk_gh_cat_treat_category FOREIGN KEY (category_id) REFERENCES gh_service_categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_cat_treat_treatment FOREIGN KEY (treatment_id) REFERENCES gh_treatments(id) ON DELETE RESTRICT
);

CREATE TABLE gh_products (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(40) NOT NULL,
    name_ar VARCHAR(150) NOT NULL,
    name_en VARCHAR(150) NOT NULL,
    image_path VARCHAR(255) NULL,
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_product_code (code),
    INDEX idx_gh_prod_cat_status_sort (category_id, status, sort_order),
    CONSTRAINT fk_gh_prod_cat FOREIGN KEY (category_id) REFERENCES gh_service_categories(id) ON DELETE RESTRICT
);

CREATE TABLE gh_product_offerings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id BIGINT UNSIGNED NOT NULL,
    treatment_id BIGINT UNSIGNED NOT NULL,
    standard_price DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    tax_class ENUM('STANDARD_RATED','ZERO_RATED','EXEMPT','OUT_OF_SCOPE') NOT NULL DEFAULT 'STANDARD_RATED',
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_offering_product_treatment (product_id, treatment_id),
    INDEX idx_gh_offering_status_sort (status, sort_order),
    INDEX idx_gh_offering_treatment (treatment_id),
    CONSTRAINT fk_gh_offering_product FOREIGN KEY (product_id) REFERENCES gh_products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_offering_treatment FOREIGN KEY (treatment_id) REFERENCES gh_treatments(id) ON DELETE RESTRICT
);
```

Migration: `2026_10_25_200000_create_gh_catalog_tables.php`. Admin UI: `/service/gh/*` (Manager-only in Phase 1).

---

## 25. General House customers, zones & B2B contracts (Phase GH-2)

```sql
CREATE TABLE gh_emirates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_emirate_name_en (name_en),
    UNIQUE KEY uq_gh_emirate_name_ar (name_ar),
    INDEX idx_gh_emirate_status_sort (status, sort_order)
);

-- Generic geographic hierarchy (A1–A3). Coexists with gh_emirates until A4 retirement.
-- parent_scope = IFNULL(parent_id, 0) so root sibling uniqueness works on MySQL.
CREATE TABLE gh_geo_areas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id BIGINT UNSIGNED NULL,
    parent_scope BIGINT UNSIGNED NOT NULL DEFAULT 0,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    type VARCHAR(60) NOT NULL, -- extensible string (country|emirate|area|…); not a DB enum
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_geo_sibling_name_en (parent_scope, name_en),
    UNIQUE KEY uq_gh_geo_sibling_name_ar (parent_scope, name_ar),
    INDEX idx_gh_geo_parent_status_sort (parent_id, status, sort_order),
    INDEX idx_gh_geo_type_status (type, status),
    CONSTRAINT fk_gh_geo_parent FOREIGN KEY (parent_id) REFERENCES gh_geo_areas(id) ON DELETE RESTRICT
);

CREATE TABLE gh_zones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    emirate_id BIGINT UNSIGNED NULL, -- legacy dual-write; nullable when no Emirate ancestor (compat 2026_11_23_152000)
    geo_area_id BIGINT UNSIGNED NULL, -- A3 nullable; NOT NULL deferred to A4
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    min_order_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    min_order_policy ENUM('VALIDATION_ONLY','SURCHARGE') NOT NULL DEFAULT 'SURCHARGE',
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_zone_emirate_name_en (emirate_id, name_en),
    UNIQUE KEY uq_gh_zone_emirate_name_ar (emirate_id, name_ar),
    INDEX idx_gh_zone_status_sort (status, sort_order),
    INDEX idx_gh_zone_emirate_status_sort (emirate_id, status, sort_order),
    INDEX idx_gh_zone_geo_status (geo_area_id, status),
    CONSTRAINT fk_gh_zone_emirate FOREIGN KEY (emirate_id) REFERENCES gh_emirates(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_zone_geo_area FOREIGN KEY (geo_area_id) REFERENCES gh_geo_areas(id) ON DELETE RESTRICT
);

CREATE TABLE gh_customers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('B2C','B2B') NOT NULL DEFAULT 'B2C',
    name_ar VARCHAR(150) NOT NULL,
    name_en VARCHAR(150) NULL,
    phone VARCHAR(40) NULL,
    email VARCHAR(190) NULL,
    billing_name VARCHAR(190) NULL,
    billing_address VARCHAR(500) NULL,
    tax_registration_number VARCHAR(80) NULL,
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    notes TEXT NULL,
    price_list_id BIGINT UNSIGNED NULL, -- GH-14: optional reusable B2C price list (FK below)
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_customer_type_status (type, status),
    INDEX idx_gh_customer_phone (phone),
    INDEX idx_gh_customer_email (email)
    -- FK fk_gh_customers_price_list → gh_price_lists(id) ON DELETE SET NULL (migration 2026_11_25_120000)
);

CREATE TABLE gh_customer_addresses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    zone_id BIGINT UNSIGNED NOT NULL,
    label VARCHAR(80) NOT NULL,
    building VARCHAR(120) NULL,
    street VARCHAR(190) NULL,
    area VARCHAR(120) NULL,
    directions VARCHAR(500) NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    default_for_customer_id BIGINT UNSIGNED NULL, -- UNIQUE: at most one default per customer
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_address_default_customer (default_for_customer_id),
    INDEX idx_gh_address_customer_default (customer_id, is_default),
    INDEX idx_gh_address_zone (zone_id),
    CONSTRAINT fk_gh_address_customer FOREIGN KEY (customer_id) REFERENCES gh_customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_address_zone FOREIGN KEY (zone_id) REFERENCES gh_zones(id) ON DELETE RESTRICT
);

CREATE TABLE gh_b2b_contracts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    reference VARCHAR(60) NOT NULL,
    effective_from DATE NOT NULL,
    effective_to DATE NULL,
    status ENUM('DRAFT','ACTIVE','EXPIRED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
    notes TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_contract_reference (reference),
    INDEX idx_gh_contract_customer_validity (customer_id, status, effective_from, effective_to),
    CONSTRAINT fk_gh_contract_customer FOREIGN KEY (customer_id) REFERENCES gh_customers(id) ON DELETE RESTRICT
);

CREATE TABLE gh_b2b_contract_offerings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    contract_id BIGINT UNSIGNED NOT NULL,
    offering_id BIGINT UNSIGNED NOT NULL,
    contract_price DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_contract_offering (contract_id, offering_id),
    INDEX idx_gh_contract_offering_offering (offering_id),
    CONSTRAINT fk_gh_co_contract FOREIGN KEY (contract_id) REFERENCES gh_b2b_contracts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_co_offering FOREIGN KEY (offering_id) REFERENCES gh_product_offerings(id) ON DELETE RESTRICT
);
```

Migration: `2026_10_25_210000_create_gh_customers_zones_contracts_tables.php`. Pricing resolution: `GhPricingResolver` (B2B: contract overrides standard; B2C GH-14: CUSTOMER_OVERRIDE → PRICE_LIST → STANDARD; inactive catalog chain excluded). Invoice surcharge math deferred to Phase 5.

### GH-14 — Individual (B2C) special pricing (Option C)

Reusable price lists + per-customer offering overrides. **B2B contracts unchanged.** Issued invoice line snapshots remain immutable.

```sql
CREATE TABLE gh_price_lists (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name_ar VARCHAR(190) NOT NULL,
    name_en VARCHAR(190) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE', -- ACTIVE|INACTIVE
    notes TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_price_lists_status_name (status, name_ar)
);

CREATE TABLE gh_price_list_offerings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    price_list_id BIGINT UNSIGNED NOT NULL,
    offering_id BIGINT UNSIGNED NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_plo_list_offering (price_list_id, offering_id),
    INDEX idx_gh_plo_list_status (price_list_id, status),
    CONSTRAINT fk_gh_plo_list FOREIGN KEY (price_list_id) REFERENCES gh_price_lists(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_plo_offering FOREIGN KEY (offering_id) REFERENCES gh_product_offerings(id) ON DELETE RESTRICT
);

CREATE TABLE gh_customer_offering_prices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    offering_id BIGINT UNSIGNED NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_cop_customer_offering (customer_id, offering_id),
    INDEX idx_gh_cop_customer_status (customer_id, status),
    CONSTRAINT fk_gh_cop_customer FOREIGN KEY (customer_id) REFERENCES gh_customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_cop_offering FOREIGN KEY (offering_id) REFERENCES gh_product_offerings(id) ON DELETE RESTRICT
);
```

Migration: `2026_11_25_120000_gh14_individual_special_pricing.php` (also adds `gh_customers.price_list_id` nullable FK → `gh_price_lists`, `nullOnDelete`). Manager-only UI via `GhPriceListPolicy` / `GhCatalogAccess::mayManage`.

---

## 26. General House orders (Phase GH-3)

Operational service requests — **not** issued invoices. Estimated line amounts are provisional labels only.

**Order reference format:** `GH-ORD-######` (zero-padded, grows beyond 6 digits if needed). Allocated via locked `gh_sequences.name = 'orders'` — never `COUNT(*)` on `gh_orders`. Independent from Mohra Gross numbering.

**Timezone policy:** Pickup window date + `HH:MM` interpreted in `config('app.timezone')` (Africa/Cairo). Stored as absolute timestamps; original window not silently rewritten.

**Initial status:** `GhPickupEligibilityService` — if `now >=` 00:00 Asia/Dubai of the pickup calendar date → `PICKUP`, else `LATER` (D-GH-022). The `gh:promote-pickup-eligible` scheduler uses the same rule.

```sql
CREATE TABLE gh_sequences (
    name VARCHAR(60) PRIMARY KEY,
    next_value BIGINT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

CREATE TABLE gh_orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(40) NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    address_id BIGINT UNSIGNED NOT NULL,
    zone_id BIGINT UNSIGNED NOT NULL,
    contract_id BIGINT UNSIGNED NULL,
    status ENUM('LATER','ACTION','PICKUP','WORKING','DELIVERY','COMPLETED','CANCELLED') NOT NULL DEFAULT 'LATER',
    pickup_starts_at TIMESTAMP NOT NULL,
    pickup_ends_at TIMESTAMP NOT NULL,
    scheduled_delivery_at TIMESTAMP NULL,  -- delivery appointment (Asia/Dubai wall → UTC). NULL allowed for legacy rows; new orders require date+time in app validation. NULL ⇒ no auto WORKING→DELIVERY
    timezone VARCHAR(64) NOT NULL DEFAULT 'Africa/Cairo',
    notes TEXT NULL,
    scheduling_notes TEXT NULL,
    pickup_driver_id BIGINT UNSIGNED NULL,
    delivery_driver_id BIGINT UNSIGNED NULL,
    estimated_subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    picked_up_at TIMESTAMP NULL,          -- future physical pickup gate
    invoice_issued_at TIMESTAMP NULL,     -- future financial lock
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_order_reference (reference),
    INDEX idx_gh_order_status_pickup (status, pickup_starts_at),
    INDEX idx_gh_order_customer_status (customer_id, status),
    INDEX idx_gh_order_pickup_driver (pickup_driver_id, status),
    INDEX idx_gh_order_delivery_driver (delivery_driver_id, status),
    INDEX idx_gh_order_zone (zone_id),
    CONSTRAINT fk_gh_order_customer FOREIGN KEY (customer_id) REFERENCES gh_customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_order_address FOREIGN KEY (address_id) REFERENCES gh_customer_addresses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_order_zone FOREIGN KEY (zone_id) REFERENCES gh_zones(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_order_contract FOREIGN KEY (contract_id) REFERENCES gh_b2b_contracts(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_order_pickup_driver FOREIGN KEY (pickup_driver_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_order_delivery_driver FOREIGN KEY (delivery_driver_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_order_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_order_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE gh_order_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    offering_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NULL,
    product_id BIGINT UNSIGNED NULL,
    treatment_id BIGINT UNSIGNED NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price_estimate DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    price_source ENUM('STANDARD','CONTRACT') NOT NULL DEFAULT 'STANDARD',
    contract_id BIGINT UNSIGNED NULL,
    product_name_ar VARCHAR(150) NOT NULL,
    product_name_en VARCHAR(150) NOT NULL,
    treatment_name_ar VARCHAR(120) NOT NULL,
    treatment_name_en VARCHAR(120) NOT NULL,
    category_name_ar VARCHAR(120) NULL,
    category_name_en VARCHAR(120) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_order_line_order_sort (order_id, sort_order),
    INDEX idx_gh_order_line_offering (offering_id),
    CONSTRAINT fk_gh_ol_order FOREIGN KEY (order_id) REFERENCES gh_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_ol_offering FOREIGN KEY (offering_id) REFERENCES gh_product_offerings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_ol_category FOREIGN KEY (category_id) REFERENCES gh_service_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_ol_product FOREIGN KEY (product_id) REFERENCES gh_products(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_ol_treatment FOREIGN KEY (treatment_id) REFERENCES gh_treatments(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_ol_contract FOREIGN KEY (contract_id) REFERENCES gh_b2b_contracts(id) ON DELETE SET NULL
);

CREATE TABLE gh_order_assignments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    driver_user_id BIGINT UNSIGNED NOT NULL,
    responsibility ENUM('PICKUP','DELIVERY') NOT NULL,
    assigned_by BIGINT UNSIGNED NULL,
    assigned_at TIMESTAMP NOT NULL,
    unassigned_at TIMESTAMP NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_assign_order_resp_current (order_id, responsibility, is_current),
    INDEX idx_gh_assign_driver_resp (driver_user_id, responsibility, is_current),
    CONSTRAINT fk_gh_oa_order FOREIGN KEY (order_id) REFERENCES gh_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_oa_driver FOREIGN KEY (driver_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_oa_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE gh_order_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(60) NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NULL,
    actor_id BIGINT UNSIGNED NULL,
    occurred_at TIMESTAMP NOT NULL,
    recorded_at TIMESTAMP NOT NULL,
    payload JSON NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_event_order_occurred (order_id, occurred_at),
    INDEX idx_gh_event_type (event_type),
    CONSTRAINT fk_gh_oe_order FOREIGN KEY (order_id) REFERENCES gh_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_oe_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
);
```

Migration: `2026_10_25_220000_create_gh_orders_tables.php`. Controllers must not overwrite `status` directly — `GhOrderStateService` is the sole status authority.

---

## 27. General House logistics (Phase GH-4)

**Business timezone:** `Asia/Dubai` via `config('general_house.timezone')` — does not change `config('app.timezone')`. See `docs/general-house/TIMEZONE.md`.

**Scheduler:** `gh:promote-pickup-eligible` every 5 minutes (requires host cron `schedule:run` for this app).

```sql
-- Additive columns on gh_orders:
-- pickup_confirmed_by, pickup_confirmation_notes,
-- delivered_at, delivered_by, delivery_notes,
-- cancelled_at, cancelled_by, cancel_reason
-- deleted_at (NULL = active; UTC), deleted_by (FK users, nullOnDelete), delete_reason VARCHAR(500)
--   Admin soft delete (D-GH-023): only LATER/PICKUP orders with no confirmed pickup and no
--   linked financial records. Rows are never hard-deleted; gh_order_events keeps ORDER_DELETED.
-- auto_promote_held, auto_promote_held_at, auto_promote_held_by, auto_promote_held_reason
--   (manager indefinite hold vs scheduler LATER→PICKUP / WORKING→DELIVERY; Resume clears)
-- timezone default for NEW rows: Asia/Dubai (existing values untouched)

CREATE TABLE gh_order_received_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    order_line_id BIGINT UNSIGNED NULL,
    offering_id BIGINT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    discrepancy_type ENUM('MATCH','SHORT','OVER','ADDITIONAL','MISSING') NOT NULL DEFAULT 'MATCH',
    unit_price_estimate DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    price_source ENUM('STANDARD','CONTRACT') NOT NULL DEFAULT 'STANDARD',
    contract_id BIGINT UNSIGNED NULL,
    pricing_review_required TINYINT(1) NOT NULL DEFAULT 0,
    staff_price_approved TINYINT(1) NOT NULL DEFAULT 0,
    product_name_ar VARCHAR(150) NOT NULL,
    product_name_en VARCHAR(150) NOT NULL,
    treatment_name_ar VARCHAR(120) NOT NULL,
    treatment_name_en VARCHAR(120) NOT NULL,
    category_name_ar VARCHAR(120) NULL,
    category_name_en VARCHAR(120) NULL,
    notes TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_recv_order_sort (order_id, sort_order),
    INDEX idx_gh_recv_offering (offering_id),
    CONSTRAINT fk_gh_recv_order FOREIGN KEY (order_id) REFERENCES gh_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_recv_line FOREIGN KEY (order_line_id) REFERENCES gh_order_lines(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_recv_offering FOREIGN KEY (offering_id) REFERENCES gh_product_offerings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_recv_contract FOREIGN KEY (contract_id) REFERENCES gh_b2b_contracts(id) ON DELETE SET NULL
);

CREATE TABLE gh_order_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    attempt_type ENUM('PICKUP','DELIVERY') NOT NULL,
    outcome ENUM('FAILED','PARTIAL') NOT NULL DEFAULT 'FAILED',
    actor_id BIGINT UNSIGNED NULL,
    occurred_at TIMESTAMP NOT NULL,
    recorded_at TIMESTAMP NOT NULL,
    notes TEXT NULL,
    payload JSON NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_attempt_order_type_occurred (order_id, attempt_type, occurred_at),
    CONSTRAINT fk_gh_attempt_order FOREIGN KEY (order_id) REFERENCES gh_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_attempt_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
);
```

Migration: `2026_10_31_110000_create_gh_logistics_tables.php`. WORKING→DELIVERY requires issued `gh_invoices` row (GH-5); no simulation path.

### GH-5 Invoice domain

Invoice numbering: `GH-INV-######` via locked `gh_sequences.name = 'invoices'`. One primary invoice per order (`UNIQUE order_id`). ISSUED rows are immutable at application level; correction workflows are deferred (schema supports future non-destructive documents). Min-order surcharge `tax_class` may be NULL until C-GH-TAX-MIN is approved — ISSUE blocked when surcharge > 0 and tax unresolved. Payment collection is GH-6 (`payment_status` defaults UNPAID).

```sql
CREATE TABLE gh_invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    number VARCHAR(32) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'DRAFT', -- DRAFT|ISSUED
    payment_status VARCHAR(20) NOT NULL DEFAULT 'UNPAID', -- UNPAID|PARTIAL|PAID
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    customer_id BIGINT UNSIGNED NOT NULL,
    customer_type VARCHAR(10) NOT NULL,
    customer_name_ar VARCHAR(191) NOT NULL,
    customer_name_en VARCHAR(191) NULL,
    customer_phone VARCHAR(40) NULL,
    billing_name VARCHAR(191) NULL,
    billing_address TEXT NULL,
    tax_registration_number VARCHAR(64) NULL,
    order_reference VARCHAR(32) NOT NULL,
    zone_id BIGINT UNSIGNED NULL,
    zone_name_ar VARCHAR(191) NULL,
    zone_name_en VARCHAR(191) NULL,
    contract_id BIGINT UNSIGNED NULL,
    contract_reference VARCHAR(64) NULL,
    lines_gross DECIMAL(12,2) NOT NULL DEFAULT 0,
    item_discount_total DECIMAL(12,2) NOT NULL DEFAULT 0,
    invoice_discount_type VARCHAR(20) NOT NULL DEFAULT 'NONE',
    invoice_discount_value DECIMAL(12,2) NOT NULL DEFAULT 0,
    invoice_discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    lines_after_discounts DECIMAL(12,2) NOT NULL DEFAULT 0,
    min_order_original_amount DECIMAL(12,2) NULL,
    min_order_effective_amount DECIMAL(12,2) NULL,
    min_order_policy VARCHAR(32) NULL,
    min_order_override_type VARCHAR(32) NOT NULL DEFAULT 'APPLY_DEFAULT',
    min_order_adjustment_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    min_order_tax_class VARCHAR(32) NULL,
    taxable_base DECIMAL(12,2) NOT NULL DEFAULT 0,
    vat_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_payable DECIMAL(12,2) NOT NULL DEFAULT 0,
    standard_vat_rate DECIMAL(5,2) NOT NULL DEFAULT 5.00,
    draft_version INT UNSIGNED NOT NULL DEFAULT 1,
    issued_at TIMESTAMP NULL,
    issued_by BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_invoice_order (order_id),
    UNIQUE KEY uq_gh_invoice_number (number),
    INDEX idx_gh_invoice_status_issued (status, issued_at),
    CONSTRAINT fk_gh_inv_order FOREIGN KEY (order_id) REFERENCES gh_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_inv_customer FOREIGN KEY (customer_id) REFERENCES gh_customers(id) ON DELETE RESTRICT
);

CREATE TABLE gh_invoice_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    received_line_id BIGINT UNSIGNED NULL,
    offering_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NULL,
    product_id BIGINT UNSIGNED NULL,
    treatment_id BIGINT UNSIGNED NULL,
    quantity INT UNSIGNED NOT NULL,
    quantity_received INT UNSIGNED NULL,
    qty_differs_from_received TINYINT(1) NOT NULL DEFAULT 0,
    unit_price DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    price_source VARCHAR(20) NOT NULL,
    contract_id BIGINT UNSIGNED NULL,
    tax_class VARCHAR(32) NOT NULL,
    tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0,
    item_discount_type VARCHAR(20) NOT NULL DEFAULT 'NONE',
    item_discount_value DECIMAL(12,2) NOT NULL DEFAULT 0,
    item_discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    line_gross DECIMAL(12,2) NOT NULL,
    line_after_item_discount DECIMAL(12,2) NOT NULL,
    allocated_invoice_discount DECIMAL(12,2) NOT NULL DEFAULT 0,
    taxable_base DECIMAL(12,2) NOT NULL DEFAULT 0,
    tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    line_total DECIMAL(12,2) NOT NULL DEFAULT 0,
    product_name_ar VARCHAR(191) NOT NULL,
    product_name_en VARCHAR(191) NULL,
    treatment_name_ar VARCHAR(191) NOT NULL,
    treatment_name_en VARCHAR(191) NULL,
    category_name_ar VARCHAR(191) NULL,
    category_name_en VARCHAR(191) NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_inv_line_sort (invoice_id, sort_order),
    CONSTRAINT fk_gh_inv_line_invoice FOREIGN KEY (invoice_id) REFERENCES gh_invoices(id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_inv_line_recv FOREIGN KEY (received_line_id) REFERENCES gh_order_received_lines(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_inv_line_offering FOREIGN KEY (offering_id) REFERENCES gh_product_offerings(id) ON DELETE RESTRICT
);

CREATE TABLE gh_invoice_adjustments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    adjustment_type VARCHAR(40) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    tax_class VARCHAR(32) NULL,
    tax_rate DECIMAL(5,2) NULL,
    tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    label_ar VARCHAR(191) NULL,
    label_en VARCHAR(191) NULL,
    payload JSON NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_inv_adj_type (invoice_id, adjustment_type),
    CONSTRAINT fk_gh_inv_adj_invoice FOREIGN KEY (invoice_id) REFERENCES gh_invoices(id) ON DELETE CASCADE
);

CREATE TABLE gh_min_order_overrides (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NOT NULL,
    override_type VARCHAR(32) NOT NULL,
    original_minimum DECIMAL(12,2) NOT NULL,
    effective_minimum DECIMAL(12,2) NOT NULL,
    adjustment_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    reason VARCHAR(500) NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    recorded_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_min_override_order (order_id, recorded_at),
    CONSTRAINT fk_gh_min_ov_invoice FOREIGN KEY (invoice_id) REFERENCES gh_invoices(id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_min_ov_order FOREIGN KEY (order_id) REFERENCES gh_orders(id) ON DELETE RESTRICT
);

-- Manager-managed standard VAT rate (settings.key = gh.standard_vat_rate).
-- Precedence: DB setting → config/general_house.php (GH_STANDARD_VAT_RATE env) fallback.
-- New invoice drafts stamp gh_invoices.standard_vat_rate; existing drafts/issued rows keep theirs.
CREATE TABLE gh_vat_rate_audits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id BIGINT UNSIGNED NOT NULL,
    old_rate DECIMAL(5,2) NULL,
    new_rate DECIMAL(5,2) NOT NULL,
    reason VARCHAR(500) NOT NULL,
    recorded_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_vat_audit_recorded (recorded_at),
    CONSTRAINT fk_gh_vat_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
);
```

Migration: `2026_10_31_140000_create_gh_invoice_tables.php`.
VAT audits: `2026_11_08_082400_create_gh_vat_rate_audits_table.php`.
Settings key: `gh.standard_vat_rate` (via `settings` table / `SettingService::KEY_GH_STANDARD_VAT_RATE`).

### GH-6 Payment ledger

See `docs/general-house/GH6_BUSINESS_DECISION_GATE.md`. Approved methods: `CASH`, `ONLINE`. Bank transfer / gateway capture / refunds disabled at application layer. Only `CONFIRMED` payments affect balance. Payment numbering: `GH-PAY-######` via `gh_sequences.name = 'payments'`.

```sql
CREATE TABLE gh_payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    reference VARCHAR(32) NOT NULL,
    method VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    external_ref VARCHAR(191) NULL,
    idempotency_key VARCHAR(64) NOT NULL,
    notes TEXT NULL,
    collector_user_id BIGINT UNSIGNED NULL,
    recorded_by BIGINT UNSIGNED NULL,
    confirmed_by BIGINT UNSIGNED NULL,
    cancelled_by BIGINT UNSIGNED NULL,
    occurred_at TIMESTAMP NOT NULL,
    recorded_at TIMESTAMP NOT NULL,
    confirmed_at TIMESTAMP NULL,
    cancelled_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_payment_reference (reference),
    UNIQUE KEY uq_gh_payment_idempotency (idempotency_key),
    UNIQUE KEY uq_gh_payment_invoice_ext_ref (invoice_id, external_ref),
    INDEX idx_gh_payment_invoice_status (invoice_id, status),
    CONSTRAINT fk_gh_pay_invoice FOREIGN KEY (invoice_id) REFERENCES gh_invoices(id) ON DELETE RESTRICT
);

CREATE TABLE gh_payment_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(40) NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NULL,
    actor_id BIGINT UNSIGNED NULL,
    occurred_at TIMESTAMP NOT NULL,
    payload JSON NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_gh_pay_event_invoice (invoice_id, occurred_at),
    CONSTRAINT fk_gh_pay_event_payment FOREIGN KEY (payment_id) REFERENCES gh_payments(id) ON DELETE RESTRICT
);
```

Migration: `2026_10_31_150000_create_gh_payment_tables.php`.

### GH-8 reporting indexes (additive)

Migration: `2026_10_31_160000_add_gh_reporting_indexes.php` — no new tables/columns.

| Table | Index |
|-------|--------|
| `gh_payments` | `idx_gh_payment_status_confirmed (status, confirmed_at)` |
| `gh_payments` | `idx_gh_payment_status_method_confirmed (status, method, confirmed_at)` |
| `gh_invoices` | `idx_gh_invoice_status_payment (status, payment_status)` |
| `gh_invoices` | `idx_gh_invoice_type_status_issued (customer_type, status, issued_at)` |
| `gh_orders` | `idx_gh_order_created (created_at)` |
| `gh_orders` | `idx_gh_order_delivered (delivered_at)` |
| `gh_orders` | `idx_gh_order_picked_up (picked_up_at)` |
| `gh_orders` | `idx_gh_order_status_pickup_ends (status, pickup_ends_at)` |

KPI definitions: `docs/general-house/REPORTING_KPIS.md`.

### GH-10 — Financial corrections (credit notes, cash refunds, payment recording corrections)

Migration: `2026_10_31_180000_create_gh_financial_correction_tables.php` — forward-only; does **not** alter issued invoice or CONFIRMED payment money columns.

| Table | Purpose |
|-------|---------|
| `gh_credit_notes` | Credit-note headers (`GH-CN-######` on issue); statuses DRAFT…ISSUED / REJECTED / CANCELLED |
| `gh_credit_note_lines` | Partial line credits with tax-class / VAT snapshots from original invoice lines |
| `gh_credit_note_events` | Immutable CN audit events |
| `gh_refunds` | Cash refunds (`GH-RF-######` on payout); ledger effect only when PAID_OUT |
| `gh_refund_events` | Immutable refund audit events |
| `gh_financial_corrections` | Payment recording error workflow (`GH-FC-######`); EXECUTE gated by config |
| `gh_financial_correction_events` | Immutable correction audit events |

Sequences in `gh_sequences`: `credit_notes`, `refunds`, `financial_corrections`.

Balance equations: `docs/general-house/GH10_BALANCE_INVARIANTS.md`.

### GH Phase 4.1 — Debit adjustments (additive corrections on issued invoices)

Migration: `2026_11_15_190000_create_gh_debit_adjustment_tables.php` — forward-only; does **not** alter issued invoice money columns, original lines, VAT snapshots, or payment rows.

| Table | Purpose |
|-------|---------|
| `gh_debit_adjustments` | Debit headers (`GH-DA-######` on issue); statuses DRAFT / ISSUED / CANCELLED; linked to invoice + order + customer |
| `gh_debit_adjustment_lines` | Positive lines: ADDITIONAL_ITEM / QUANTITY_INCREASE / PRICE_INCREASE with tax-class / VAT snapshots |
| `gh_debit_adjustment_events` | Immutable debit-adjustment audit events |

Sequence in `gh_sequences`: `debit_adjustments`.

SSOT equation: `net = max(0, invoice_total + issued_debits − issued_credits)`; `remaining_due = max(0, net − cash_net)`.

### GH driver cash custody (physical cash bag)

Migration: `2026_11_15_180000_create_gh_driver_cash_custody_tables.php`.

Custody is **not** customer AR and settlements are **not** revenue. Customer invoice payments remain on `gh_payments`; custody tracks physical cash held by drivers until manager settlement.

| Table | Purpose |
|-------|---------|
| `gh_driver_cash_collections` | Actual cash collected at delivery (`GH-DCC-######`); optional `payment_id` link |
| `gh_driver_cash_settlements` | Manager handoff from driver (`GH-DCS-######`); never creates invoice payments |
| `gh_driver_cash_balances` | Per-driver materialized totals (`collected_total`, `settled_total`, `outstanding`) with row locks |
| `gh_driver_cash_events` | Immutable custody audit events |

Sequences: `driver_cash_collections`, `driver_cash_settlements`.

#### Manual settlement allocations & reversals

Migration: `2026_11_18_190000_add_gh_driver_cash_settlement_allocations_and_reversals.php` — additive only; existing collections / settlements / balances / events are not changed. Settlements recorded before this migration have no allocations and show as **unallocated** until a manager allocates them manually (audited, no balance change).

The manager chooses which collections a settlement covers and how much of each (no FIFO, no auto-distribution). `Σ allocations = settlement.amount` at posting; an allocation never exceeds the collection's remaining (`collection.amount − Σ effective allocations`). Allocations of a reversed settlement stop counting ("effective" = settlement has no reversal row). Reversal is a compensating row — the settlement and its allocations are never edited or deleted.

```sql
-- Composite keys that let the FKs below enforce "same driver" in the database
ALTER TABLE gh_driver_cash_collections ADD UNIQUE KEY uq_gh_dcc_id_driver (id, driver_id);
ALTER TABLE gh_driver_cash_settlements ADD UNIQUE KEY uq_gh_dcs_id_driver (id, driver_id);

CREATE TABLE gh_driver_cash_settlement_allocations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    settlement_id BIGINT UNSIGNED NOT NULL,
    collection_id BIGINT UNSIGNED NOT NULL,
    driver_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,              -- CHECK chk_gh_dcsa_amount_positive (amount > 0)
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    batch_key VARCHAR(64) NOT NULL,             -- settlement idempotency key, or the later manual-allocation key
    allocated_by BIGINT UNSIGNED NOT NULL,      -- FK users.id (restrict)
    allocated_at TIMESTAMP NOT NULL,            -- UTC
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    KEY idx_gh_dcsa_collection (collection_id),
    KEY idx_gh_dcsa_batch (batch_key),
    KEY idx_gh_dcsa_driver_allocated (driver_id, allocated_at),
    CONSTRAINT fk_gh_dcsa_settlement_driver FOREIGN KEY (settlement_id, driver_id)
        REFERENCES gh_driver_cash_settlements (id, driver_id) ON DELETE RESTRICT,
    CONSTRAINT fk_gh_dcsa_collection_driver FOREIGN KEY (collection_id, driver_id)
        REFERENCES gh_driver_cash_collections (id, driver_id) ON DELETE RESTRICT
);

CREATE TABLE gh_driver_cash_settlement_reversals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL,             -- GH-DCR-######, UNIQUE uq_gh_dcsr_reference
    settlement_id BIGINT UNSIGNED NOT NULL,     -- UNIQUE uq_gh_dcsr_settlement (one reversal per settlement)
    driver_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,              -- = settlement.amount; CHECK chk_gh_dcsr_amount_positive
    currency CHAR(3) NOT NULL DEFAULT 'AED',
    reason VARCHAR(500) NOT NULL,               -- mandatory
    reversed_by BIGINT UNSIGNED NOT NULL,       -- FK users.id (restrict); any GH manager incl. the one who settled (not the driver); one step, no approval
    reversed_at TIMESTAMP NOT NULL,             -- UTC
    idempotency_key VARCHAR(64) NOT NULL,       -- UNIQUE uq_gh_dcsr_idempotency
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    KEY idx_gh_dcsr_driver_reversed (driver_id, reversed_at),
    CONSTRAINT fk_gh_dcsr_settlement_driver FOREIGN KEY (settlement_id, driver_id)
        REFERENCES gh_driver_cash_settlements (id, driver_id) ON DELETE RESTRICT
);
```

Sequence: `driver_cash_settlement_reversals` (seeded by the migration). CHECK constraints are MySQL/MariaDB only; services validate amounts on every engine. Lock order for every write: driver balance row → settlement → collections.

Settlement status per collection / order / invoice (derived, never stored — `GhCashSettlementQueryService`): `NOT_APPLICABLE` (no driver cash collected, e.g. paid directly to the company), `NOT_SETTLED`, `PARTIAL`, `SETTLED`.

## 29. General House UAT additions — contract sequence & driver list order

Migration: `2026_11_04_120000_*` — forward-only, idempotent.

* `gh_sequences.name = 'contracts'` — locked sequence for B2B contract references `GH-CTR-######` (`GhContractReferenceService`). Seeded to `MAX(numeric suffix of existing gh_b2b_contracts.reference)` so historical references stay unique. `gh_b2b_contracts.reference` stays `UNIQUE`; it is immutable after create (never accepted on update).
* `gh_driver_list_positions` — a driver's personal ordering of actionable tasks.

```sql
CREATE TABLE gh_driver_list_positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    driver_user_id BIGINT UNSIGNED NOT NULL,   -- FK users.id (cascade)
    list_type VARCHAR(16) NOT NULL,            -- PICKUP | DELIVERY
    order_id BIGINT UNSIGNED NOT NULL,         -- FK gh_orders.id (cascade)
    position INT UNSIGNED NOT NULL DEFAULT 0,
    operational_group_key VARCHAR(40) NULL,    -- GH-09 route bucket override (NULL = geographic zone)
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_driver_list_order (driver_user_id, list_type, order_id),
    KEY idx_gh_driver_list_pos (driver_user_id, list_type, position),
    KEY idx_gh_dlp_op_group (driver_user_id, list_type, operational_group_key)
);

CREATE TABLE gh_driver_list_group_positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    driver_user_id BIGINT UNSIGNED NOT NULL,
    list_type VARCHAR(16) NOT NULL,
    group_key VARCHAR(40) NOT NULL,            -- z{zone_id} | _unassigned
    position INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_dlgp_driver_list_group (driver_user_id, list_type, group_key),
    KEY idx_gh_dlgp_pos (driver_user_id, list_type, position)
);

CREATE TABLE gh_driver_list_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    driver_user_id BIGINT UNSIGNED NOT NULL,
    list_type VARCHAR(16) NOT NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_dlr_driver_list (driver_user_id, list_type)
);

CREATE TABLE gh_driver_list_undos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    driver_user_id BIGINT UNSIGNED NOT NULL,
    list_type VARCHAR(16) NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    before_revision BIGINT UNSIGNED NOT NULL,
    after_revision BIGINT UNSIGNED NOT NULL,
    snapshot JSON NOT NULL,                   -- previous groups + order_ids
    consumed_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_dlu_driver_list (driver_user_id, list_type)
);
```

GH-09 (legacy): `GhDriverRouteSequenceService` previously wrote `gh_driver_list_*`. **GH-09 V2** replaces ordering authority with a mixed global sequence (below). Legacy tables retained, not independently writable.

### GH-09 V2 — global mixed operational sequence

Migration: `2026_11_25_160000_gh09_v2_global_mixed_ops_sequence.php`. Task identity = `(order_id, task_type)` with `task_type` `PICKUP`|`DELIVERY`. SSOT: `GhOpsGlobalSequenceService`.

```sql
CREATE TABLE gh_ops_global_revisions (
    id TINYINT UNSIGNED PRIMARY KEY,           -- singleton id=1
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

CREATE TABLE gh_ops_task_acceptance (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    task_type VARCHAR(16) NOT NULL,            -- PICKUP
    accepted_at TIMESTAMP NOT NULL,
    accepted_by BIGINT UNSIGNED NULL,
    accepted_role VARCHAR(32) NOT NULL,        -- MANAGER | CUSTOMER_CARE | DRIVER
    arrangement_status VARCHAR(24) NOT NULL,   -- PENDING | SEQUENCED
    driver_visible TINYINT(1) NOT NULL DEFAULT 0,
    sequenced_at TIMESTAMP NULL,
    sequenced_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_ops_task_acceptance (order_id, task_type),
    KEY idx_gh_ops_accept_pending (arrangement_status, driver_visible),
    CONSTRAINT fk_gh_ops_accept_order FOREIGN KEY (order_id) REFERENCES gh_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_ops_accept_by FOREIGN KEY (accepted_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_gh_ops_accept_seq_by FOREIGN KEY (sequenced_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE gh_ops_task_positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    task_type VARCHAR(16) NOT NULL,            -- PICKUP | DELIVERY
    position INT UNSIGNED NOT NULL DEFAULT 0,
    operational_group_key VARCHAR(40) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_ops_task (order_id, task_type),
    KEY idx_gh_ops_task_pos (position),
    CONSTRAINT fk_gh_ops_task_order FOREIGN KEY (order_id) REFERENCES gh_orders(id) ON DELETE CASCADE
);

CREATE TABLE gh_ops_task_group_positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_key VARCHAR(40) NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_ops_task_group (group_key)
);

CREATE TABLE gh_ops_global_undos (
    id TINYINT UNSIGNED PRIMARY KEY,           -- singleton id=1
    actor_user_id BIGINT UNSIGNED NULL,
    before_revision BIGINT UNSIGNED NOT NULL,
    after_revision BIGINT UNSIGNED NOT NULL,
    snapshot JSON NOT NULL,
    consumed_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

Operational group overrides never change `address_id` / `zone_id` / driver assignment / lifecycle.

## 30. GNRL Operations — app version policies

Migration: `2026_11_08_101000_create_gh_app_version_policy_tables.php`.

One policy row per `(platform, channel)` — Android/iOS × TEST/LIVE. Comparisons use numeric `latest_build` / `minimum_build` only.

```sql
CREATE TABLE gh_app_version_policies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    platform VARCHAR(16) NOT NULL,              -- android | ios
    channel VARCHAR(8) NOT NULL,               -- test | live
    latest_version_name VARCHAR(50) NULL,
    latest_build INT UNSIGNED NOT NULL DEFAULT 0,
    minimum_build INT UNSIGNED NOT NULL DEFAULT 0,
    update_mode VARCHAR(32) NOT NULL DEFAULT 'OPTIONAL', -- OPTIONAL | REQUIRED_BY_MINIMUM
    update_url VARCHAR(500) NULL,
    release_notes_ar TEXT NULL,
    release_notes_en TEXT NULL,
    publication_status VARCHAR(16) NOT NULL DEFAULT 'UNPUBLISHED',
    package_id VARCHAR(191) NULL,
    sha256 CHAR(64) NULL,
    artifact_path VARCHAR(255) NULL,
    updated_by BIGINT UNSIGNED NULL,
    published_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_gh_app_version_platform_channel (platform, channel),
    CONSTRAINT fk_gh_app_version_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE gh_app_version_policy_audits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    policy_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    action VARCHAR(50) NOT NULL,
    before_json JSON NULL,
    after_json JSON NULL,
    reason VARCHAR(500) NULL,
    recorded_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_gh_app_version_audit_policy FOREIGN KEY (policy_id) REFERENCES gh_app_version_policies(id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_app_version_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
);
```

Trusted channel for version-check = `config(general_house.android_app.channel)`. Client `app_channel` cannot select another environment's policy.
