# Equipment Rental — UI Design System and Shared Components

Use this guide when building or reviewing React pages. It describes the styles and component interfaces in the current frontend while the backend moves from Express to Laravel.

For an example of a borrower workflow, see [My Loans](../src/MyLoans.jsx). For user-facing instructions, see the [User Guide](user-guide.md).

## Source files

| Path                          | Responsibility                                                         |
| ----------------------------- | ---------------------------------------------------------------------- |
| `src/index.css`               | Global colors, type, spacing, focus indicators and responsive headings |
| `src/App.css`                 | Page layout, navigation, tables, forms, badges and dialogs             |
| `src/components/`             | Shared components and the development-only Laravel health check        |
| `src/utils/formatDisplay.mjs` | Readable labels for stored values                                      |
| `src/utils/dates.mjs`         | Calendar dates and recorded timestamps                                 |
| `src/utils/dashboard.mjs`     | Equipment totals and loan summaries                                    |
| `src/utils/loanDisplay.mjs`   | Equipment lookup and checkout ordering                                 |

Examples assume a page directly inside `src/`. Adjust imports for nested pages. The page supplies its records, state and event handlers.

## Color Palette

| Purpose           | Color   | CSS Variable          |
| ----------------- | ------- | --------------------- |
| Page background   | #131416 | --color-background    |
| Surface           | #181A1D | --color-surface       |
| Border            | #2A2E33 | --color-border        |
| Primary text      | #E6E6E6 | --color-text          |
| Muted text        | #A8B0B8 | --color-muted         |
| Primary button    | #3D7A5A | --color-primary       |
| Primary hover     | #32664B | --color-primary-hover |
| Active navigation | #6FBF8E | --color-active        |
| Links             | #7AA7F0 | --color-link          |
| Success           | #6FBF8E | --color-success       |
| Error             | #F87171 | --color-error         |
| Warning           | #FBBF24 | --color-warning       |

| Additional use                  | Color   | CSS variable          |
| ------------------------------- | ------- | --------------------- |
| Menu background                 | #1D2024 | --color-surface-2     |
| Navigation highlight            | #24282D | --color-surface-3     |
| Menu border                     | #3A3F45 | --color-border-strong |
| Emphasized text                 | #F2F2F2 | --color-strong        |
| Secondary details               | #8A929A | --color-subtle        |
| Avatar and brand tag background | #173D2A | --badge-success-bg    |
| Avatar and brand tag text       | #8FDCB0 | --badge-success-fg    |
| Navigation count background     | #5A1F22 | --badge-danger-bg     |
| Navigation count text           | #FF9B9B | --badge-danger-fg     |

Reuse existing variables when adding styles. For equipment and loan statuses, use `StatusBadge` so the component chooses the label and CSS class.

### Inventory status and controls

Use the returned `status` for the badge, status filter and totals. Laravel includes active loans in that value. Keep all four statuses distinct and label `checked_out` as **Checked out**. The results count reflects the filtered rows, while the summary cards count every item.

Search name, asset tag, description and location locally. Treat a null description or location as empty text. Preserve response order. Use **No equipment found.** for empty results and **Equipment not found.** for a missing detail record. Only staff see editing, deletion and history controls.

### Equipment history panel

Show **Loan History** under the selected item’s details for Lab Staff and Department Leads. Keep the inventory details visible while history loads. On an error, display the request message in the panel. Show zero counts and **No loan history found for this equipment.** only after a successful empty response.

Preserve [API ordering](authentication.md#equipment-loan-history-api) and use the loan ID as the row key. A null return date counts as **Active** even when the due date has passed. Use `formatDateTime` for checkout and return, `formatDate` for the due date and `formatDisplay` for the return condition. Changing items must clear the old panel and ignore late responses.

### Account management forms

Use **Users** for the directory and the shared create and edit form. The [account API](authentication.md#user-management-api) returns numeric status flags. Show **Active** or **Inactive** and send a boolean on edits. Show the password field only on creation. Preserve entered password spaces. Validate byte length separately from the name and email character limits.

Lab Staff can view staff rows but only manage borrowers. Show privileged roles only to Department Leads. Disable self-deletion, identify the target in the confirmation dialog and retain the row after cancellation or a conflict. When a user edits their own profile, refresh their identity in context or clear it on self-deactivation. Keep account details visible if the separate history request fails.

### Equipment management forms

Use the same form for **Add Equipment** and **Edit Equipment**. Limit name, asset tag and location to 150, 100 and 150 characters respectively. Trim submitted text. Compare asset tags without regard to case and exclude the current item. Mark invalid inputs with `aria-invalid` and connect each message through `aria-describedby`. Keep server validation authoritative.

Compare each final selection with its initial display, including a selection changed and then reverted. The [edit contract](authentication.md#equipment-management-api) defines two independent Boolean flags.

| Final edit | Send on PUT |
| --- | --- |
| Neither selection changed | Both `preserve_status` and `preserve_condition` set to true |
| Only status changed | `preserve_condition` set to true |
| Only condition changed | `preserve_status` set to true |
| Both changed | Omit both flags |

Omit both flags on creation. Disable controls during submission. On a failed save, keep the form values and display the server error. On a successful save followed by a failed refresh, direct the user to reload before resubmitting.

The **Delete Equipment** dialog identifies the item by name and tag and focuses **Cancel**. Confirmation sends a bodyless DELETE. Remove only the matching row after success. Cancellation and conflicts leave the list intact.

## Typography

The font stack is `system-ui, "Segoe UI", Roboto, sans-serif`.

| Element      | Desktop | Mobile |
| ------------ | ------- | ------ |
| Base text    | 16px    | 16px   |
| Small text   | 14px    | 14px   |
| Page heading | 28px    | 24px   |
| Subheading   | 20px    | 18px   |

## Spacing and Layout

| Variable          | Value  |
| ----------------- | ------ |
| --spacing-xs      | 4px    |
| --spacing-sm      | 8px    |
| --spacing-md      | 16px   |
| --spacing-lg      | 24px   |
| --spacing-xl      | 32px   |
| --container-width | 1200px |
| --form-width      | 480px  |
| --header-height   | 60px   |
| --border-radius   | 6px    |

At widths of 768px and below, page padding drops from 24px to 16px, page header actions stack below the heading, and heading sizes decrease. The body has a minimum width of 320px. Check navigation separately at narrow widths.

## Shared CSS Classes

### Page Layout

| Class            | Purpose                           |
| ---------------- | --------------------------------- |
| page-container   | Standard page width and padding   |
| page-header      | Heading and primary action layout |
| page-description | Muted page description            |

### Navigation and dashboard

| Selector                              | Behavior                                                        |
| ------------------------------------- | --------------------------------------------------------------- |
| `.site-header`, `.site-header__inner` | Keep the header at the top and align its contents in a 60px row |
| `.brand`, `.brand__tag`               | Style the brand and its compact label                           |
| `.breadcrumb`                         | Display secondary navigation above page content                 |
| `.nav-item[aria-current="page"]`      | Highlight the current page with a background and underline      |
| `.nav__count`                         | Display a numeric badge beside a navigation item                |
| `.header-actions`, `.icon-btn`        | Align header controls and style icon buttons                    |
| `.user-menu`, `.avatar`, `.menu`      | Position the account menu below its trigger                     |
| `.dashboard-stats`, `.dashboard-stat` | Arrange cards in a grid with a minimum column width of 160px    |
| `.dashboard-section`                  | Separate dashboard sections with 32px of top spacing            |
| `.loan-filters`                       | Wrap filters onto additional rows as space decreases            |
| `.page-footer .page-container`        | Space footer content across the page                            |

### Buttons

| Class         | Purpose                    |
| ------------- | -------------------------- |
| btn           | Required base button class |
| btn-primary   | Primary actions            |
| btn-secondary | Secondary actions          |
| btn-danger    | Destructive actions        |

Button examples

```jsx
<>
  <button className="btn btn-primary">Add Equipment</button>

  <button className="btn btn-secondary">Edit</button>

  <button className="btn btn-danger">Delete</button>
</>
```

### Tables

| Class           | Purpose                     |
| --------------- | --------------------------- |
| table-container | Responsive table wrapper    |
| data-table      | Shared table appearance     |
| cell-number     | Right-aligned numbers       |
| cell-date       | Right-aligned dates         |
| cell-actions    | Right-aligned action column |
| row-actions     | Grouped row action buttons  |
| cell-muted      | Muted or missing values     |

Tables should use horizontal dividers, consistent padding, readable column headings, and no visible database ID columns.

### Forms

| Class              | Purpose                             |
| ------------------ | ----------------------------------- |
| data-form          | Standard form container             |
| form-group         | Label and input grouping            |
| form-control       | Input, select, and textarea styling |
| required-indicator | Required field indicator            |
| field-error        | Inline validation error             |
| field-help         | Supplemental instructions           |
| form-actions       | Grouped form buttons                |

Reuse the same form for adding and editing a resource. Set the native `disabled` attribute when a button or control is unavailable. Disabled buttons and form controls use 50% opacity and a blocked cursor.

### Check-in form

[Loans.jsx](../src/Loans.jsx) opens a confirmation form from an outstanding row. Keep the equipment name, asset tag and borrower visible. Use the loan ID for [PATCH](authentication.md#equipment-return-api). Preserve condition and notes after an error. Disable repeated submission while saving and keep other check-in buttons disabled through refresh.

After success, clear the form and reload the staff list. Returned rows appear only in All with no Check In action. If refresh fails, retain the success message, hide the stale list and direct staff to reload. [React coverage](../tests/react/EquipmentReturn.vitest.jsx) exercises these states.

### Checkout form

[Checkout.jsx](../src/Checkout.jsx) matches `name (asset_tag)` and `name (email)` against the current options. Keep numeric IDs in the request and use the database calendar strings directly for the minimum and suggested due dates. Avoid converting these values through a browser time zone.

Disable all fields and the submit button while saving. On failure, preserve the selections and show the API error. After success, clear both selections and refresh the options. If that read fails, keep the confirmation visible, hide the stale form and direct staff to reload. The [checkout tests](../tests/react/EquipmentCheckout.vitest.jsx) cover these states through the shared client.

### Authentication and session feedback

Use the same interface for both authentication providers. [Login](../src/Login.jsx) submits through the shared authentication service. [App](../src/App.jsx) renders feedback across route changes. [Header](../src/Header.jsx) and the logout page use [useLogout](../src/hooks/useLogout.js).

| State | Display and interaction |
| --- | --- |
| Restoring a session | Render `LoadingState` with **Checking session...**. Keep the guest menu and protected content hidden until the check resolves. |
| Entering credentials | Associate visible Email and Password labels with required inputs. Use `autocomplete="username"` and `autocomplete="current-password"`. Mask the password. |
| Login in progress | Disable the inputs and submit button. Display **Logging in...** and prevent repeated submissions. |
| Failed login | Announce the safe message as an alert. Keep the email, clear the password and re-enable the form. |
| Expired session | Show the shared error above the route. The **Dismiss** button has the accessible name **Dismiss authentication message**. |
| Role denied | Display **Access denied** and an explanation. Leave the account signed in. |
| Logout in progress | Disable the action and display **Logging out...** until the request settles. |

Borrowers see Browse Equipment and My Loans. Staff see Dashboard, Equipment, Loans and Users. Only the staff header requests the administrative overdue list. The Loans badge hides zero, caps its visual count at `99+` and exposes the actual overdue count in its accessible label.

## Shared React Components

### PageHeader

Provides consistent page headings, descriptions, and primary actions.

```jsx
import PageHeader from "./components/PageHeader";

<PageHeader title="Equipment" description="Manage equipment inventory.">
  <button className="btn btn-primary">Add Equipment</button>
</PageHeader>;
```

Wrap page content in a container using `className="page-container"`.

### DataTable

Provides consistent table styling, horizontal scrolling, and empty states.

```jsx
import DataTable from "./components/DataTable";

<DataTable isEmpty={equipment.length === 0} emptyMessage="No equipment found.">
  <thead>
    <tr>
      <th scope="col">Equipment</th>
      <th scope="col">Asset Tag</th>
    </tr>
  </thead>
  <tbody>
    {equipment.map((item) => (
      <tr key={item.id}>
        <td>{item.name}</td>
        <td>{item.asset_tag}</td>
      </tr>
    ))}
  </tbody>
</DataTable>;
```

Use the `cell-date`, `cell-number`, and `cell-actions` classes on the appropriate table headers and cells.

### StatusBadge

Converts stored status values into readable, consistently styled badges.

```jsx
import StatusBadge from "./components/StatusBadge";

<>
  <StatusBadge status={equipment.status} />
  <StatusBadge status={loan.status} />
</>;
```

Supported statuses

| Stored Value | Display Label | Background | Text    |
| ------------ | ------------- | ---------- | ------- |
| available    | Available     | #203D2B    | #8BDFA8 |
| checked_out  | Checked out   | #473719    | #F0CE8A |
| maintenance  | Maintenance   | #49301E    | #F3BA88 |
| retired      | Retired       | #35383D    | #BFC5CE |
| active       | Active        | #203D2B    | #8BDFA8 |
| inactive     | Inactive      | #35383D    | #BFC5CE |
| overdue      | Overdue       | #481F25    | #FCA5A5 |
| returned     | Returned      | #20334D    | #93C5FD |

Unrecognized statuses display as Unknown.

### Feedback

Provides consistent feedback and application states.

```jsx
import { Message, LoadingState, EmptyState } from "./components/Feedback";
```

```jsx
<>
  <Message type="success">Equipment updated successfully.</Message>

  <Message type="error">Failed to retrieve equipment.</Message>

  <Message type="warning">Equipment is unavailable.</Message>

  <LoadingState>Loading equipment...</LoadingState>

  <EmptyState>No equipment found.</EmptyState>
</>
```

Errors use `role="alert"`. Success, warning, loading and empty messages use `role="status"`. The default message type is success.

Only display empty states after a successful request returns no records. API failures should display an error message.

### FormField

Provides accessible labels, required indicators, and inline validation messages.

```jsx
import FormField from "./components/FormField";

<FormField
  label="Equipment name"
  id="equipment-name"
  required
  error={errors.name}
>
  <input
    id="equipment-name"
    name="name"
    className="form-control"
    required
    aria-invalid={Boolean(errors.name)}
    aria-describedby={errors.name ? "equipment-name-error" : undefined}
  />
</FormField>;
```

The `required` prop adds a visual marker. Set `required` on the input to enable native validation. Match the input ID to the field ID and reference the error ID only while the error exists. The parent handles values, validation and events.

### ConfirmDialog

Provides a consistent confirmation dialog for destructive actions.

```jsx
import ConfirmDialog from "./components/ConfirmDialog";

<ConfirmDialog
  open={showDeleteDialog}
  title="Delete equipment?"
  message="This action cannot be undone."
  confirmLabel="Delete"
  onConfirm={handleDelete}
  onCancel={() => setShowDeleteDialog(false)}
/>;
```

The native dialog opens with `showModal()`. Cancel receives initial focus. Both Escape and Cancel call `onCancel`. The backdrop dims the page and the dialog is at most 480px wide.

The parent component manages dialog state and the confirmed action. Close the dialog after cancellation or successful confirmation.

## Shared Utilities

### Human-Readable Values

Use `formatDisplay` to convert stored values into readable labels.

```jsx
import { formatDisplay } from "./utils/formatDisplay.mjs";

<tr>
  <td>{formatDisplay(user.role)}</td>
  <td>{formatDisplay(equipment.equipment_condition)}</td>
</tr>;
```

Display examples

- lab_staff becomes Lab staff.
- department_lead becomes Department lead.
- checked_out becomes Checked out.
- excellent becomes Excellent.
- Missing values become an em dash.

Use `cell-muted` when displaying missing table values.

### Date Formatting

Continue using the existing shared date helper.

```jsx
import { formatDate } from "./utils/dates.mjs";

<td className="cell-date">{formatDate(loan.due_date)}</td>;
```

Do not introduce additional date-formatting functions or independently convert calendar due dates into JavaScript Date objects.

Use `formatDateTime` for a timestamp that includes a time. It appends the recorded hours, minutes and seconds without converting to the browser’s time zone. Both helpers default to `N/A` for missing values.

| Call                                    | Display                |
| --------------------------------------- | ---------------------- |
| `formatDate("2026-12-18")`              | Dec 18, 2026           |
| `formatDateTime("2026-12-18 09:05:00")` | Dec 18, 2026, 09:05:00 |
| `formatDate(null, "—")`                 | —                      |

### Borrower summary and My Loans

[Home](../src/Home.jsx) uses the existing page header, primary link and dashboard stat styles for the borrower summary. [My Loans](../src/MyLoans.jsx) keeps the four-column table, shared date formatter and Active or Overdue badges. Preserve the order supplied by the [personal loan API](authentication.md#borrower-loans-api).

Both pages call [useBorrowerLoans](../src/hooks/useBorrowerLoans.js). Count every row once as outstanding and count only `status === "overdue"` in the overdue subset. Show loading or an error until a valid collection arrives. A successful empty array displays two zero counts on home and the empty message on My Loans. Keep the administrative flags below exclusive to the staff dashboard.

### Dashboard summaries

```jsx
import { summarizeDashboard } from "./utils/dashboard.mjs";

// Pass only outstanding loans. The helper counts every supplied row.
const summary = summarizeDashboard(equipment, activeLoans);
```

- `totalEquipment` counts all items, including retired items.
- `available`, `checkedOut` and `maintenance` count the corresponding equipment statuses.
- `activeLoans` is the length of the supplied loan list.
- `overdue` and `dueThisWeek` are separate lists sorted by ascending due date.

The helper checks `is_overdue === 1` and `due_this_week === 1`. A boolean `true` or string `"1"` will be skipped. When moving an endpoint to Laravel, verify these types or normalize them before calling the helper.

### Staff loan views

[Loans](../src/Loans.jsx) requests the full [staff summary](authentication.md#staff-loan-api) once and filters by status. Keep overdue items in Active and completed rows in All. After a successful return, the `loan-returned` event tells the mounted [header](../src/Header.jsx) to refresh its overdue count. An older response cannot replace the latest count.

[Active User Loans](../src/ActiveUserLoans.jsx) and [User History](../src/UserHistory.jsx) share [useStaffBorrowerLoans](../src/hooks/useStaffBorrowerLoans.js). Changing the ID clears the previous selection and invalidates pending requests. Show a distinct message for loading, no records or an error. Fetch inventory only for nonempty results.

### Loan display

```jsx
import {
  findEquipment,
  sortLoansByCheckoutDate,
} from "./utils/loanDisplay.mjs";

// IDs must have the same type on both records.
const item = findEquipment(equipment, loan.equipment_id);
const newestFirst = sortLoansByCheckoutDate(loans);
```

A missing match returns `undefined`. Handle it before reading item properties. Sorting returns a new array and leaves the original order intact. Both loan and dashboard sorting compare strings, so pass consistent year-first dates before applying display formatting.

## Accessibility and Responsive Design

Global keyboard focus uses a 2px link-colored outline with a 3px offset. Preserve that indicator when styling custom controls.

- Provide descriptive form labels.
- Associate validation errors with their inputs.
- Preserve visible keyboard focus indicators.
- Use semantic HTML elements.
- Provide alternative text for meaningful images.
- Maintain readable color contrast.
- Use descriptive buttons and links.
- Verify keyboard navigation.
- Verify mobile layouts.
- Allow wide tables to scroll horizontally.

## Verification checklist

- [ ] Check that a slow session response never exposes the wrong menu or protected page.
- [ ] Verify keyboard login, retry, dismissal and logout. Confirm only one request is submitted on a double click.
- [ ] Switch accounts and check that the previous account’s details and overdue count do not persist.
Use this checklist when a frontend change affects the relevant workflow. Record results in the pull request.

- [ ] Check the affected page on desktop and at 320px, 768px and 769px.
- [ ] Navigate the header, account menu, form fields and actions by keyboard.
- [ ] Check that each page has a main landmark and a descriptive heading.
- [ ] Verify that a wide table scrolls inside its container.
- [ ] Check loading, successful, empty and failed requests separately.
- [ ] Confirm that errors are associated with the correct fields.
- [ ] Verify that Escape and Cancel close a confirmation dialog without deleting data.
- [ ] Check status labels, missing values and due dates against the original records.
- [ ] Confirm dashboard counts with active, overdue and returned loans.
- [ ] Record any accessibility audit with the page, date and build tested.

## Local checks

Run these checks from the repository root for frontend changes.

```bash
npm run lint
npm run build
npm run test:dates
npm run test:loan-display
npm run test:dashboard
npm run test:auth-errors
npm run test:react
```

Run `npm run test:react -- tests/react/EquipmentInventory.vitest.jsx tests/react/EquipmentInteractions.vitest.jsx tests/react/EquipmentManagement.vitest.jsx`. Inventory and management tests use the real API client with mocked HTTP responses. Interaction tests mock the client and check form behavior, filtering and request payloads.

The Express integration suite also runs in CI. For local database-dependent tests, verify that the environment points to a disposable test database before running `npm test -- --runInBand`. See the [README](../README.md) for environment setup.

Formatting is optional. To check this guide without rewriting other files, run the following command.

```bash
npx prettier --check docs/ui-design-system.md
```

## Related documentation

- [Application architecture](architecture.md)
- [User guide](user-guide.md)
- [Application screenshots](screenshots/)
