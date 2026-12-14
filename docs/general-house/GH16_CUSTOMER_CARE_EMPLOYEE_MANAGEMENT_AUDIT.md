# GH-16 — Customer Care Employee Management Audit

**Environment:** TEST only — `https://generalsys.idigital-cs.com`  
**Database:** `d14098_general`  
**Mode:** Read-only audit. No implementation, no database mutation, no password change, no migration, no LIVE change, no commit/push/deploy, no screenshots.

**Reference account (unchanged during this audit):**

| Field | Value |
|-------|--------|
| User ID | `33` |
| Email | `care.uat@generalsys.test` |
| Role | `CUSTOMER_CARE` |
| Status | `ACTIVE` |
| Employee code | `EMP-717121` |
| Service assignment | `service` only |

TEST user count remained `33`. Customer Care count remained `1`.

---

## 1. Current behavior

Customer Care owner UAT passed operational GH checks. The dedicated Care account still does **not** appear on the Manager employee list.

Verified on TEST with Manager `id=1` and Care `id=33`:

| Check | Result |
|-------|--------|
| `GET /admin/employees` | HTTP 200; no `/admin/employees/33/edit` link |
| Search by email `care.uat@generalsys.test` | Care row absent |
| Search by name `Customer Care UAT` | Care row absent |
| Search by code `EMP-717121` | Care row absent |
| Status filter `ACTIVE` / `INACTIVE` | Care row absent |
| `GET /admin/employees/create` | HTTP 200; role option `CUSTOMER_CARE` present |
| `GET /admin/employees/33/edit` | HTTP 200; password, status, Service and Product fields present |
| `/valuation/assignments` | HTTP 200; Care account listed |
| Assistant `GET /admin/employees/create` | HTTP 200; `CUSTOMER_CARE` option absent |
| Assistant `GET /admin/employees/33/edit` | HTTP 403 |

The Manager can create and edit Care through the employee form if the create page or direct edit URL is used. After create/update, the controller redirects to `/admin/employees`, where the Care account is invisible again.

There is **no role filter** on the employee list. Search covers name, job title, employee code, and team-leader name. It does not search email. Status filter exists. Those filters cannot surface Care because the query excludes the role before search/status run.

---

## 2. Root cause

The employee list uses a hardcoded role allow-list that includes `SALES` and omits `CUSTOMER_CARE`.

```106:114:app/Services/Employees/EmployeeService.php
    public function paginate(?string $search, ?string $status, int $perPage = 25, ?User $actor = null)
    {
        $roles = $actor?->isAssistant()
            ? [User::ROLE_EMPLOYEE, User::ROLE_DRIVER, User::ROLE_TEAM_LEADER]
            : [User::ROLE_EMPLOYEE, User::ROLE_DRIVER, User::ROLE_TEAM_LEADER, User::ROLE_ACCOUNTANT, User::ROLE_ASSISTANT, User::ROLE_SALES];

        return User::query()
            ->with(['profile', 'teamLeaders'])
            ->whereIn('role', $roles)
```

`EmployeeController::index()` authorizes Manager/Assistant, then renders that paginator (`app/Http/Controllers/Admin/EmployeeController.php` lines 23–37). Search and status filters are applied **after** `whereIn('role', $roles)` (`EmployeeService.php` lines 115–136). A Care account can never appear, even with an exact name or employee-code search.

This is not the same gate as create/edit:

- Manager role selector includes Care: `User::staffRolesTheyMayAssign()` lines 463–474, rendered by `resources/views/admin/employees/_form.blade.php` lines 63–69.
- Store/update validation uses that same assignable-role list: `app/Http/Requests/Admin/EmployeeRequest.php` line 181.
- Manager may edit any non-Manager staff record, including Care: `User::mayEditStaff()` lines 484–487 and `EmployeePolicy::update()` lines 34–36.
- Assistant cannot assign Care and cannot edit Care: `staffRolesTheyMayAssign()` lines 477–479 and `mayEditStaff()` lines 490–492.

GH-05 added the Care role, create/edit role option, module assignment, and operational GH permissions. The Manager employee list, dashboard staff counts, and several HR rosters were not extended to include `CUSTOMER_CARE`. GH-05 docs deny HR/payroll **to the Care user as actor**. They do not document that Managers should be unable to find Care accounts in Employee Management.

**Conclusion:** list exclusion is an incomplete GH-05 employee-management integration. It is not a documented product rule that Managers must hide Care staff records.

Sales is already on the Manager employee list. Care is the newer operational role that was left out of that list.

---

## 3. Employee management capability matrix

Two different questions are separated below:

- **Manager administers Care** = HR employee-management of a Care account.
- **Care acts as Care** = permissions of the Customer Care user after login.

| Capability | Manager → Care account | Care user themselves | Assistant → Care account |
|------------|------------------------|----------------------|--------------------------|
| Appear on `/admin/employees` | **No** | N/A | N/A (Assistant list is field staff + TL only) |
| Search / status filter finds Care | **No** | N/A | N/A |
| Role filter | Does not exist for any role | N/A | N/A |
| Open create form | Yes | No (`/admin/*` 403) | Yes, but Care role not offered |
| Create Care through normal UI | **Yes**, then account disappears from list | No | **No** — role validation rejects Care |
| Open direct edit URL | **Yes** | 403 | **403** |
| Edit name, email, role, status, contract, modules | **Yes** | No self-service profile (`/profile` 403) | No |
| Reset / set password | **Yes**, blank keeps current password (`UpdateEmployeeRequest` lines 7–10; form lines 53–59) | No password-change screen | No |
| Activate / suspend / reactivate | **Yes**, via `status` on the edit form (lines 228–236). Inactive login is redirected to `/account/inactive` (`EnsureUserIsActive`) | Suspended Care cannot use the workspace | No |
| Assign Service / Product | **Yes**, employee form and `/valuation/assignments` (Manager-only; all **active** users, including Care) | Cannot assign modules | Assistant cannot sync valuation modules |
| Impersonate Care | Possible only if Manager impersonation is enabled; start route is Manager-only | N/A | No |
| Clock / daily report / leave requests | Manager clock routes exist; Care is not on HR rosters | **403** — Care is absent from clock, report, requests, dashboard, salary role middleware | N/A |
| Shifts / rest days / vacation credit / attendance history | Care omitted from `operationsVisibleRoles()` | Care cannot self-serve those HR pages | Assistant ops lists also omit Care |
| Payroll generate / advances | Care omitted from payroll-eligible roles and advance employee pickers | Care cannot open `/admin/payroll` (403) | Accountant/Manager payroll UI also would not list Care |
| GH operational workspace | Manager may operate GH | Yes, with Service assignment | N/A |

---

## 4. Missing functionality

### Manager employee management

1. Care accounts are absent from the Manager employee list.
2. Search and status filters cannot find them.
3. There is no role filter that could isolate Care.
4. Create/update success redirects to a list that hides the saved Care account.
5. Dashboard staff totals use `User::operationsVisibleRoles()` (`DashboardStatsService.php` lines 19–24), which also omits Care and Sales.

### Password and account lifecycle

Password set/reset exists only on the employee edit form. There is no self-service forgot-password or Care profile password change. Because the list hides Care, the Manager’s normal path to that password field is broken. The capability still exists on the direct edit URL.

Activation and suspension are implemented on that same edit form. They are operationally incomplete because the Manager cannot find the account, and an inactive Care account also disappears from `/valuation/assignments` (`ValuationAssignmentService::paginateAssignees()` lines 54–58 lists **active** users only).

### HR eligibility for Care employees

Care is excluded from:

- Clock and daily-report routes (`routes/web.php` lines 655–668) and `User::mayUseClock()` lines 432–441
- Self-service requests/leave (`routes/web.php` lines 677–688)
- Employee dashboard/profile/salary (`routes/web.php` lines 644–652)
- Shift assignment roster and `actorMayAssignTo()` (`ShiftAssignmentService.php` lines 183–211)
- Rest-day roster (`RestDayService.php` lines 148–176)
- Vacation credit roster (`VacationBalanceService.php` lines 169–199)
- Attendance/history visible employees (`TeamMembershipService.php` lines 47–54)
- Daily-report review list (`DailyReportService.php` lines 281–292)
- Missing-report roster (`MissingDailyReportService.php` lines 54–57)
- Payroll generate (`PayrollGenerator.php` lines 276–278)
- Advance employee pickers (`AdvanceController.php` lines 33–50; `StoreAdvanceRequest.php` lines 23–32)
- Annual report employee gate (`AnnualReportController.php` lines 31–33)

`mustSubmitDailyReports()` returns true for every user (`User.php` lines 427–429), but Care cannot open `/report` because the clock/report route group excludes `CUSTOMER_CARE`. That is an unused flag, not a working Care attendance flow.

These HR exclusions currently match GH-05 statements that Care users themselves do not receive HR/payroll access. They are **not** evidence that Managers should be unable to administer the Care employee record.

---

## 5. Security and authorization implications

1. **List hiding is not authorization.** Direct `GET/PUT /admin/employees/33` succeeds for a Manager. Anyone who knows the numeric ID can edit Care even though the list implies the account is unmanaged.
2. **Create/update/list are inconsistent.** Store and update are authorized and persist Care. Index then conceals the result. That is an operations defect and an audit-trail problem: newly created Care staff look missing.
3. **Assistant gates are consistent with each other** and stricter than Manager: Assistant cannot create or edit Care. That matches `staffRolesTheyMayAssign()` and `mayEditStaff()`. It should stay unless the owner expands Assistant HR scope.
4. **Valuation assignments is a back door around the hidden list**, but only for **active** users and only for module toggles, not password/status/HR data.
5. **Inactive Care handling is split.** Login succeeds, then `EnsureUserIsActive` blocks the workspace. Module assignment UI drops inactive users. Manager can still open the edit URL and reactivate, if the ID is known.
6. **Care operational GH access is independent of the employee list.** Hiding Care from HR lists does not remove Service workspace access. Conversely, adding Care to the employee list would not grant Care Manager/payroll powers.
7. **Do not treat Care-as-actor 403s as proof that Manager administration should stay hidden.** Clock/payroll denial for the Care login and Manager inability to find the Care employee record are separate controls.

---

## 6. Recommended corrections

These are recommendations only. Implementation waits for owner approval.

1. Add `CUSTOMER_CARE` to the **Manager** employee-list role allow-list in `EmployeeService::paginate()`. Keep the Assistant list unchanged unless the owner wants Assistants to manage Care.
2. After create/update of a Care account, keep redirecting to the employee list **only after** Care rows are visible there.
3. Add an employee-list **role filter**, including Customer Care, so Managers can isolate the role.
4. Keep Manager create/edit/password/status/module controls. They already work on the direct URL.
5. Keep Assistant unable to assign or edit Care unless the owner explicitly expands that scope.
6. Keep `/valuation/assignments` as a Manager module tool. If inactive Care must remain assignable after suspension, include inactive users or document that reactivation happens on the employee edit form first.
7. Do **not** automatically grant Care clock, leave, shifts, or payroll. Those need a separate owner decision.
8. If Care later becomes payroll-eligible, add Care to payroll/advance role lists in the same change and keep Team Leader payroll privacy intact.
9. Align dashboard staff counts with whatever the owner decides is “staff.” Today those counts omit both Sales and Care.

---

## 7. Decisions requiring owner approval

1. Should Manager Employee Management list, search, and status-filter Customer Care accounts? **Recommended: yes.**
2. Should the employee list gain a role filter? **Recommended: yes.**
3. Should Assistants remain unable to create/edit Care? **Recommended: yes, keep current Assistant restriction.**
4. Should Care employees clock in/out and submit daily reports like Sales? Current behavior: **no**.
5. Should Care employees request leave/vacation and appear on shift, rest-day, vacation-credit, and attendance rosters? Current behavior: **no**.
6. Should Care employees be payroll-eligible and eligible for advances? Current behavior: **no**. GH-05 treated Care payroll as denied; changing that is a money-rule change.
7. Should Care have a self-service profile/password page? Current behavior: **no**.
8. After suspension, should inactive Care remain visible on `/valuation/assignments`? Current behavior: active users only.
9. Should dashboard staff totals include Care? Current behavior: no.

Until those decisions are approved, the only clear defect relative to Manager employee administration is: **Care can be created and edited, but cannot be found on the employee list.**

---

## 8. Expected database impact

Listing, search, role filter, and Manager edit discoverability need **no schema change**. `users.role` already includes `CUSTOMER_CARE`. The UAT account already exists.

No data backfill is required to show existing Care rows once the list query includes the role.

If the owner later enables Care attendance or payroll, that is application eligibility, not a new role enum. Payroll generation would start creating Care payroll rows only after an authorized generate run. That is a future money-sensitive change and must not be bundled into a list-visibility fix without approval.

```text
DATABASE CHANGES: NO
SCHEMA MIGRATIONS CREATED: NOT APPLICABLE
DATA MIGRATION OR BACKFILL: NOT APPLICABLE
PRODUCTION DEPLOYMENT PROCEDURE: NOT APPLICABLE — audit only
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

---

## 9. Proposed regression tests

Do not implement until the owner approves the corresponding correction.

**Manager list visibility**

- Manager `GET /admin/employees` includes an active Care user.
- Search by Care name and employee code returns that row.
- Status `INACTIVE` returns a suspended Care user and hides them from the active default? Keep current status-filter semantics: default list currently shows active and inactive together unless filtered. Assert Care appears in the unfiltered list and in the matching status filter.
- Role filter, if added, returns only Care when `CUSTOMER_CARE` is selected.

**Create / edit / password / status**

- Manager create form contains `CUSTOMER_CARE`.
- Manager can store a Care user and then find that user on the index.
- Manager can open edit, change password, and log in with the new password.
- Blank password on update keeps the previous hash.
- Manager can set Care `INACTIVE`; subsequent Care requests redirect to `/account/inactive`.
- Manager can set Care `ACTIVE` again; Service workspace returns.

**Assistant and Care authorization**

- Assistant create form does not offer `CUSTOMER_CARE`.
- Assistant store with `role=CUSTOMER_CARE` is 422.
- Assistant edit/update of a Care user is 403.
- Care `GET /admin/employees` and `/admin/employees/{id}/edit` are 403.

**Assignments**

- Manager employee form and `/valuation/assignments` can grant/revoke Service and Product for Care.
- Care with Service can open GH orders; Care without Service cannot operate GH.

**HR eligibility, only if owner later approves those changes**

- Care clock/report/leave allowed or denied according to the approved matrix.
- Payroll generate includes or excludes Care according to the approved money rule.
- Team Leader still receives 403 on payroll.

**Non-regression**

- Existing Sales/Accountant/Assistant rows remain on the Manager list.
- Assistant list still excludes Accountant/Sales/Care unless the owner expands Assistant scope.
- Existing GH Care operational tests remain green.

---

## 10. Audit limits

- TEST GET checks used the existing Care UAT account and did not submit create/update/password/status forms.
- Browser visual UAT was not run; screenshots remain forbidden.
- No application code or TEST rows were changed.

STOP. Await owner approval before implementation.
