# Equipment Rental — User Guide

## 1. Introduction

Equipment Rental is a web-based application designed to simplify equipment inventory management, borrowing, returns, and equipment accountability.

The application provides a centralized interface for managing equipment availability, tracking outstanding loans, monitoring overdue equipment, and maintaining historical records.

### 1.1 Purpose

This guide provides instructions for completing common application tasks, understanding account permissions, and resolving common issues.

### 1.2 Intended Audience

Equipment Rental supports three user roles.

| Role            | Primary Responsibilities                                      |
| --------------- | ------------------------------------------------------------- |
| Borrower        | View equipment availability and monitor personal loans        |
| Lab Staff       | Manage equipment, borrower accounts, checkouts, and returns   |
| Department Lead | Oversee equipment operations, user accounts, and staff access |

### 1.3 Application Access

An active user account is required to access protected application functionality.

Users sign in using their registered email address and password.

Equipment Rental supports the following account roles:

- Borrower.
- Lab Staff.
- Department Lead.

Your assigned role determines which application features and operations you are permitted to access.

Existing compatible account credentials remain valid during the transition to Laravel authentication.

Users do not need to create replacement accounts or reset compatible passwords solely because of the backend migration.

Contact an authorized staff member or application administrator if you require an account, assistance signing in, or clarification regarding your assigned permissions.

### 1.4 Documentation Scope

This guide describes the application functionality available during the current development phase.

Equipment Rental is undergoing an incremental backend migration from Express to Laravel.

During this transition, the application supports two authentication configurations.

| Configuration | Available Functionality                                                                                            |
| ------------- | ------------------------------------------------------------------------------------------------------------------ |
| Express       | Existing application functionality, including equipment management, borrowing, returns, and account administration |
| Laravel | Sign-in, inventory, account administration, checkout, returns, personal loans, staff loan lists, borrower history and equipment history run in Laravel. |

Express remains the default configuration while the remaining application features are migrated.

Both configurations use the same menus for each role.

The application configuration is managed by the developer or application administrator. Users do not need to select an authentication provider when signing in.

The instructions in Sections 4 through 8 apply to both configurations when the rental services are available.

Interface elements, navigation, and screenshots may change as improvements are introduced.

Some screenshots may display the original Equipment Checkout branding.

For local installation and development instructions, see the [Project README](../README.md).

## 2. User Roles and Permissions

Use the table below to check which features your account can use.

| Functionality              | Borrower | Lab Staff | Department Lead |
| -------------------------- | -------- | --------- | --------------- |
| View equipment             | Yes      | Yes       | Yes             |
| View own outstanding loans | Yes      | No        | No              |
| Add equipment              | No       | Yes       | Yes             |
| Edit equipment             | No       | Yes       | Yes             |
| Delete eligible equipment  | No       | Yes       | Yes             |
| Check out equipment        | No       | Yes       | Yes             |
| Check in equipment         | No       | Yes       | Yes             |
| View all and active loans  | No       | Yes       | Yes             |
| View overdue loans         | No       | Yes       | Yes             |
| View registered users      | No       | Yes       | Yes             |
| View equipment history     | No       | Yes       | Yes             |
| Manage borrower accounts   | No       | Yes       | Yes             |
| Manage staff accounts      | No       | No        | Yes             |
| Assign staff roles         | No       | No        | Yes             |
| View borrower loan history | No       | Yes       | Yes             |
| View active borrower loans | No       | Yes       | Yes             |
| Delete own account         | No       | No        | No              |

### 2.1 Account Management Restrictions

- Lab Staff can view registered users and manage borrower accounts.
- Lab Staff can reactivate inactive borrowers. They cannot change an account’s role or create, edit or delete a Lab Staff or Department Lead account.
- Department Leads can manage borrower and staff accounts.
- Ask a Department Lead to promote a borrower or change staff access.
- Users cannot delete their own accounts.

### 2.2 Account Status

Accounts may be activated or deactivated by authorized personnel.

An active account is required to sign in.

Deactivated accounts cannot establish a new authenticated session.

When an account is deactivated, the next protected request or session check ends access. The server also checks for deleted accounts.

Account deactivation preserves historical equipment and loan records.

If your account has been deactivated or you believe your account status is incorrect, contact an authorized staff member or application administrator.

Once a session has been revoked, sign in again after your account is reactivated.

### 2.3 Authorization

Application permissions are determined by the authenticated user's assigned role.

The application server enforces access restrictions for protected application functionality.

| What happened | What to do |
| --- | --- |
| The application asks you to sign in again (401). | Sign in. If your account is inactive, contact an administrator. |
| You are signed in and see Access Denied (403). | Check the permissions table above. Staff should use the loan management pages for borrower information. |
| You can sign in, but inventory or loans will not load. | Report the page, time and message to your administrator. Never send passwords or session cookies. |
| Your role changed while you were signed in. | Refresh the page to update the menu. The server uses the current role on the next protected request. |

Contact an authorized staff member if your available permissions do not match your assigned responsibilities.

## 3. Getting Started

### 3.1 Logging In

![Application Login](screenshots/25-login.png)

1. Open the Equipment Rental application.
2. Select Login.
3. Enter your registered email address.
4. Enter your password.
5. Submit the login form.

Borrowers see **Browse Equipment** and **My Loans**. Lab Staff and Department Leads see **Dashboard**, **Equipment**, **Loans** and **Users**. Open your account menu to check your role.

During sign-in the button reads **Logging in...**. Wait for it to finish. If your credentials are rejected, the email remains on the form and you must enter the password again.

If you cannot log in, verify your credentials before attempting another login.

### 3.2 Logging Out

1. Open the user dropdown menu in the application header.
2. Select **Log out** and wait for the Login link to appear.
3. Verify that your authenticated session has ended.

Successful logout ends your current authentication session.

Refreshing the application after logout should not automatically restore the terminated session.

If another tab still shows a protected page, refresh it. You should return to the login page. Close all tabs on a shared computer.

Always log out when finished, especially when using a shared or public computer.

Closing a browser tab does not guarantee that your authentication session has ended.

### 3.3 Invalid Login Credentials

Login may be unsuccessful if:

- The email address is missing or incorrectly formatted.
- The password is missing.
- The email address or password is incorrect.
- The account is inactive.
- The account is unavailable.
- A temporary login restriction is active.

For security purposes, invalid credentials and unavailable accounts may produce the same error message.

If login fails:

1. Verify your registered email address.
2. Confirm that your password is entered correctly.
3. Check whether Caps Lock is enabled.
4. Review any displayed error message.
5. Contact an authorized staff member if the problem continues.

Never provide your password to another person when requesting assistance.

### 3.4 Session Persistence

Equipment Rental uses authentication sessions to maintain your signed-in state.

Refreshing the application may restore your authenticated account automatically when your session remains valid.

Your session may end when:

- You select Logout.
- Your session expires.
- Your account is deactivated.
- Your account is removed.
- Your browser removes or rejects the required cookies.
- The application invalidates your existing session.

If you see **Your session has expired. Please log in again.**, sign in and reopen the page. Dismissing the message only hides it. If you were checking out or returning an item, check the active loan list before submitting again.

Unsaved information may be lost when an authentication session expires.

### 3.5 Session Expiration

Authentication sessions expire following a configured period of inactivity.

The current Laravel development configuration uses a 120-minute idle session lifetime.

The session lifetime may differ between development and production environments.

If your session expires:

1. Return to the login page.
2. Sign in using your registered credentials.
3. Return to the application feature you were using.
4. Verify whether your previous operation completed before submitting it again.

When processing equipment checkouts, returns, or account changes, verify the current record before repeating an interrupted operation.

### 3.6 Temporary Login Restrictions

Laravel authentication limits repeated login requests to help protect user accounts.

A temporary restriction may occur after multiple login requests associated with the same account and network address or a large number of requests from the same network address.

If you receive a message indicating too many login attempts:

1. Stop submitting additional login requests.
2. Wait for the temporary restriction to expire.
3. Verify your email address and password.
4. Attempt to sign in again.
5. Contact an authorized staff member if the restriction continues.

Repeatedly submitting the login form is unnecessary.

A temporary login restriction does not necessarily indicate that your account has been permanently disabled.

### 3.7 Browser Cookies and Session Errors

Equipment Rental requires browser cookies to maintain authentication sessions.

If the application reports a session or security token error:

1. Confirm that cookies are permitted for the application.
2. Refresh the application.
3. Reopen the application using its normal web address.
4. Sign in again if prompted.
5. Contact an authorized staff member if the error continues.

Use the same application web address throughout your session.

Avoid submitting outdated login forms from browser tabs that have remained open for an extended period.

### 3.8 Authentication During the Backend Migration

Equipment Rental currently supports both Express and Laravel authentication configurations.

The same compatible account credentials can be used with either configuration.

Each configuration maintains its own authentication session.

With the rental services connected, both configurations support browsing, active borrower loans, equipment and account management, checkout and return. The [role table](#2-user-roles-and-permissions) explains who can use each feature.

If the application configuration changes during development, you may need to sign in again.

Signing in through one configuration does not automatically sign you in through the other configuration.

Logging out of one configuration does not automatically terminate an independent session established through the other configuration.

Contact the application administrator if you require functionality that is unavailable in the current configuration.

## 4. Borrower Guide

Borrowers can view equipment inventory and monitor their own outstanding loans.

On the home page, **Outstanding loans** counts everything you still have checked out. **Overdue loans** counts the items in that total whose due date has passed. For example, three outstanding loans with one overdue means you have three items to return.

Choose **View My Loans** to see each item. Select **Equipment Lab** in the header to return home. Reopen either page to see changes after staff check out or return equipment. If the page shows an error, the count is unknown. Sign in again if your session expired.

### 4.1 Viewing Equipment

![Equipment Inventory](screenshots/05-equipment-list.png)

Open the equipment inventory to review:

- Equipment name.
- Asset tag.
- Description.
- Location.
- Availability status.
- Equipment condition.
Search by name, asset tag, description or location. Combine **Status** and **Condition** to narrow the list. **Clear Filters** restores all items. The totals above the table always describe the full inventory.

In Laravel mode, an item with an open loan cannot appear as **Available**, even after the due date. An item marked **Maintenance** or **Retired** stays unavailable. Select **View** for details. If you see **Equipment not found.**, return to the list and refresh it before trying again.

Contact a staff member to borrow or return equipment.

### 4.2 Viewing My Loans

![Borrower My Loans](screenshots/24-my-loans.png)

1. Open My Loans.
2. Review your currently borrowed equipment.
3. Check the checkout date, due date, and loan status.
4. Return equipment by its assigned due date.

My Loans lists your outstanding items in order of due date. Each entry shows the item name, checkout date, due date and status. An item due today stays **Active**. It becomes **Overdue** on the next calendar day according to the rental system if it is still out. Returned items leave this view and remain in the loan history available to authorized staff.

If you have no outstanding loans, the application displays “You currently have no active loans.”

Borrowers cannot access another borrower's loan records or perform administrative operations.

## 5. Lab Staff and Department Lead Guide

Lab Staff and Department Lead are responsible for managing equipment, users, checkouts, returns, and loan records.

### 5.1 Dashboard

The administrative Dashboard provides an overview of equipment
inventory and loan activity, including equipment availability,
outstanding loans, and overdue equipment.

Use the application navigation to access Equipment, Loans,
and Users according to your assigned permissions.

### 5.2 Equipment Management

#### Viewing Equipment

1. Open Equipment from the navigation menu.
2. Use the search field to locate equipment.
3. Combine the status and condition filters as needed. Select **Clear Filters** to reset your search.
4. Select an equipment record to view its details.
5. Review equipment information and available loan history.

Authorized users can add, edit, and delete eligible equipment
records from the consolidated Equipment interface.

#### Adding Equipment

1. Select **+ Add Equipment**.
2. Enter the equipment information.
3. Select the appropriate status and condition.
4. Select **Add Equipment**.
5. Verify that the equipment was added successfully.

| Field               | Requirement                              |
| ------------------- | ---------------------------------------- |
| Equipment Name      | Required, maximum 150 characters         |
| Asset Tag           | Required, unique, maximum 100 characters |
| Description         | Optional                                 |
| Location            | Optional, maximum 150 characters         |
| Status              | Defaults to Available                    |
| Equipment Condition | Defaults to Good                         |

New equipment defaults to Available status and Good condition. If a tag is already in use, search for the existing item before creating another. Changing capitalization does not make the tag unique.

#### Editing Equipment

1. Locate the equipment item in the inventory.
2. Select **Edit**.
3. Update the necessary information.
4. Select **Save Changes**.
5. Verify the updated equipment record.

Leave **Status** and **Condition** unchanged when editing a location or description. If someone returns a camera as damaged while the form is open, a location-only edit keeps the new condition and maintenance status. If you change a selection and then change it back before saving, the application also keeps the latest stored value.

Use checkout and check-in to record loans. If an active loan blocks a status change, cancel the edit and refresh the list. Verify the loan before trying again. An overdue item stays on loan until staff record its return.

If the application reports that the save succeeded but the list could not refresh, reload the page and verify the change before submitting again.

#### Deleting Equipment

1. Locate the equipment item.
2. Select Delete.
3. Review the confirmation prompt.
4. Confirm or cancel the deletion.

Any active or returned loan prevents deletion. If you see **Equipment has related records and cannot be deleted**, the item and its loan history remain in place. Select **View** to check the history.

After the item has been returned, use **Edit** to set its status to **Retired** if it should leave active service.

Always verify that an equipment item is no longer on loan before retiring it.

### 5.3 Equipment Statuses

| Status      | Description                                   |
| ----------- | --------------------------------------------- |
| Available   | Equipment is available for checkout.          |
| Checked Out | Equipment is currently borrowed.              |
| Maintenance | Equipment requires maintenance or inspection. |
| Retired     | Equipment is no longer in active service.     |

### 5.4 Equipment Conditions

| Condition | Description                                        |
| --------- | -------------------------------------------------- |
| Excellent | Equipment is in excellent physical condition.      |
| Good      | Equipment is in normal working condition.          |
| Fair      | Equipment shows noticeable wear.                   |
| Poor      | Equipment shows significant wear or deterioration. |
| Damaged   | Equipment has documented damage.                   |

## 6. Loan Management

### 6.1 Checking Out Equipment

![Equipment Checkout](screenshots/14-default-return-date.png)

1. Open Loans from the navigation menu.
2. Select New Checkout.
3. Search for and select available equipment.
4. Search for and select the borrower.
5. Review the suggested due date. It starts 14 days from today. You can choose today or a later date.
6. Submit the checkout.
7. Verify that the loan appears in the active loan list.

Before completing the checkout:

- Verify the equipment is available.
- Verify the correct borrower has been selected.
- Verify the borrower is eligible to receive equipment.
- Verify the due date is correct.

Select the full equipment label with its asset tag and the full borrower label with their email. Only active borrower accounts can receive equipment. An overdue item stays checked out until it is returned.

After confirmation, the form clears your selections and refreshes the list. If the form says checkout succeeded but the refresh failed, reload the page and check Active Loans. Avoid submitting the same loan again. If another staff member took the item or the borrower became ineligible, refresh the choices before trying again.

### 6.2 Checking In Equipment

![Equipment Check-In](screenshots/26-check-in.png)

1. Open **Loans** and select **Active** or **Overdue**.
2. Locate the equipment being returned.
3. Select Check In.
4. Verify the equipment, asset tag, and borrower.
5. Select the return condition.
6. Enter optional condition notes.
7. Confirm the check-in.
8. Verify the successful return confirmation.
9. Confirm that the loan leaves the active list. Check the equipment status before lending the item again.

Available return conditions:

| Condition     | Description                                     |
| ------------- | ----------------------------------------------- |
| Working       | Equipment was returned in working condition.    |
| Damaged       | Equipment was returned with damage.             |
| Missing Parts | Equipment was returned with missing components. |

Condition notes can be used to document damage, missing parts, or other issues discovered during inspection.

Working items become available for another checkout. Damaged items and those with missing parts go to maintenance. The system records the return time automatically. Completed loans leave Active, Overdue and the borrower’s My Loans. Staff can still find them under **All** and in equipment and borrower history.

If a check-in succeeds but the list fails to refresh, reload **Loans** and check **All** before taking further action. If another staff member already returned the item, refresh the list and verify the loan ID. A later checkout of the same item has its own ID.

### 6.3 Viewing Active Loans

Open the active-loan functionality to review equipment that has been checked out but has not yet been returned.

Use this information to identify outstanding equipment, responsible borrowers, and upcoming return dates.

### 6.4 Viewing Overdue Loans

Open **Loans** and select **Overdue**. The table shows the equipment, asset tag, borrower, checkout date and due date. Select **Check In** when an item comes back.

The dashboard counts every outstanding item under **Active loans**. **Overdue loans** counts the past-due items within that total. An item due today stays on time. **Due this week** includes today through Sunday, using the database calendar.

The badge beside **Loans** shows how many items are overdue. It refreshes after check-in. Open the dashboard to see the earliest deadlines first.

An overdue loan remains outstanding until its return is processed.

### 6.5 Viewing Loans

Select a view on **Loans** to filter the current list.

- **Active** includes every outstanding item, including overdue items.
- **Overdue** shows outstanding items whose due date has passed.
- **All** includes current and completed loans. Only outstanding items have a check-in action.

Use the available loan actions to process equipment returns
and review loan information.

## 7. User Management

![User Management](screenshots/10-users-list.png)

Lab Staff can view the user list and manage borrowers. When editing a borrower, keep the role set to Borrower. Ask a Department Lead to change a role or manage a staff account. To retain an account and its loan history while ending access, deactivate the account.

### 7.1 Creating a User

1. Open the user creation form.
2. Enter the user's name.
3. Enter a unique email address.
4. Enter a password.
5. Select the appropriate role.
6. Submit the form.
7. Verify that the account was created successfully.

| Field    | Requirement                             |
| -------- | --------------------------------------- |
| Name     | Required                                |
| Email    | Required and unique                     |
| Password | Required                                |
| Role     | Borrower, Lab Staff, or Department Lead |

Use up to 100 characters for the name and 255 for the email address. A new account starts active. The password must contain visible content and fit within 72 UTF-8 bytes. Some characters take several bytes. Spaces at either end count toward the limit and remain part of the password.

Assign administrative roles only to authorized personnel.

### 7.2 Editing a User

1. Locate the user in the user management interface.
2. Select Edit.
3. Update the necessary account information.
4. Save the changes.
5. Verify the updated account information.

Editable account information includes:

- Name.
- Email address.
- Assigned role.
- Active account status.

Editing a profile leaves its password unchanged. If a save succeeds but the list fails to refresh, reload before submitting again. A Department Lead who changes their own role can lose access to this page.

### 7.3 Deactivating a User

1. Locate the user account.
2. Select Edit.
3. Change the account's active status to inactive.
4. Save the changes.

Deactivation allows staff to mark an account as inactive without permanently removing its historical records.

### 7.4 Deleting a User

1. Locate the user account.
2. Select Delete.
3. Review the confirmation prompt.
4. Confirm or cancel the deletion.

Any loan blocks deletion, including an overdue or returned loan. If you see **User has loan history and cannot be deleted**, use **Edit → Account Status → Inactive** to end access and keep the records.

Users cannot delete their own accounts.

### 7.5 Viewing Users

1. Open Users from the navigation menu.
2. Search or filter the registered users.
3. Select a user to view individual account details.
4. Review account information and borrower loan history.

Authorized users can create, edit, activate, deactivate,
and delete eligible user accounts.

## 8. Equipment and Borrower History

### 8.1 Equipment History

Lab Staff and Department Leads can review one item at a time.

1. Open **Equipment** and locate the item by name or asset tag.
2. Select **View** and scroll to **Loan History** on the details page.
3. Check the total, active and returned counts. The newest checkout appears first. Each checkout has its own row, even when the same person borrows the item again.

Each row shows the borrower’s current name, checkout time, due date, return time, return condition and status. **Active** includes overdue items until they are returned. **Not returned** means there is no recorded return time. Use **Loans** to identify overdue items.

An unused item displays **No loan history found for this equipment.** A loading error means the history could not be retrieved. Reopen the item before repeating a checkout or return. Borrowers can view their own outstanding loans under **My Loans**.

### 8.2 Borrower History

1. Open **Users** and search by name or email.
2. Select **View** and locate **Loan History**.
3. Review the newest checkout first. Each time an item goes out, it gets a separate loan record. Earlier returns stay visible even after the account is deactivated.

Borrower history includes equipment information, asset tags, checkout dates, due dates, return dates, and return conditions.

### 8.3 Active Borrower Loans

1. Locate the borrower.
2. Open the borrower's active loans.
3. Review outstanding equipment and required return dates.

If the borrower has no active loans, the application displays an appropriate message.

Equipment history is accessible through individual equipment
detail pages.

Borrower loan history is accessible through individual user
detail pages.

Historical records preserve checkout dates, required return
dates, return information, and loan status.

## 9. Application Messages

The application provides feedback during user operations.

| Message Type  | Meaning                                                                      |
| ------------- | ---------------------------------------------------------------------------- |
| Success       | The requested operation completed successfully.                              |
| Error         | The requested operation failed.                                              |
| Warning       | Additional attention may be required.                                        |
| Loading       | The application is retrieving or processing information.                     |
| Empty State   | No matching records are available.                                           |
| Access Denied | Your account does not have permission to access the requested functionality. |

Review error messages before attempting an operation again.

### 9.1 Authentication Messages

Use these messages to decide what to do next.

| Message                                          | Meaning                                                                                     | Recommended Action                        |
| ------------------------------------------------ | ------------------------------------------------------------------------------------------- | ----------------------------------------- |
| Please enter a valid email address and password. | The form could not be validated. | Check both fields and try again. |
| Invalid email or password. | The account could not be authenticated. | Verify your email and re-enter your password. |
| Too many attempts. Please wait before trying again. | Sign-in is temporarily restricted. | Wait before retrying. |
| Your security token has expired. Please try again. | The form needs a fresh security token. | Refresh and confirm the current record before retrying. |
| The service is temporarily unavailable. Please try again later. | A service could not complete the request. | Wait and verify the outcome of any pending change. |
| You do not have permission to perform this action. | Your role does not permit this action. | Check the role in your account menu. |

The interface may display additional information or use different wording depending on the active authentication configuration.

### 9.2 Session and Access Messages

| Situation                    | Recommended Action                                                                       |
| ---------------------------- | ---------------------------------------------------------------------------------------- |
| Returned to the login page   | Sign in again if your previous session has expired.                                      |
| Access denied                | Confirm that your assigned role permits the requested operation.                         |
| Missing navigation options   | Verify that the requested feature is available in the current application configuration. |
| Account no longer accessible | Contact an authorized staff member to verify your account status.                        |
| Session cannot be restored   | Confirm that browser cookies are enabled and sign in again.                              |

Contact an authorized staff member or application administrator if the problem continues.

## 10. Mobile and Accessibility

The application is designed to support desktop and mobile browser usage.

Users can navigate using a mouse, touchscreen, or keyboard.

Wide tables may require horizontal scrolling on smaller screens.

Status labels provide readable descriptions in addition to color indicators.

## 11. Troubleshooting

### 11.1 Authentication and Account Access

| Problem                                 | Recommended Action                                                                                              |
| --------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Unable to log in                        | Verify your email address and password or contact staff.                                                        |
| Invalid email or password               | Confirm your credentials and check whether Caps Lock is enabled.                                                |
| Too many login attempts                 | Wait for the temporary login restriction to expire.                                                             |
| Account is inactive                     | Contact an authorized staff member to verify your account status.                                               |
| Unexpected logout                       | Sign in again and verify that your account remains active.                                                      |
| Session expires                         | Sign in again and verify any interrupted operation before repeating it.                                         |
| Login does not persist after refreshing | Verify that browser cookies are permitted for the application.                                                  |
| Security token or CSRF error            | Refresh the application and submit the request again.                                                           |
| Access denied                           | Verify that your account has the appropriate role.                                                              |
| Missing navigation options              | Confirm that the requested feature is available in the current application configuration.                       |
| Account permissions appear outdated     | Refresh the application or sign out and sign in again.                                                          |
| Unable to log out                       | Verify your internet connection, refresh the application, and retry logout. Confirm that the session has ended. |

If authentication problems continue, contact an authorized staff member or application administrator.

### 11.2 Equipment and Loan Operations

| Problem                      | Recommended Action                                               |
| ---------------------------- | ---------------------------------------------------------------- |
| Equipment unavailable        | Verify its status and outstanding loans.                         |
| Duplicate asset tag          | Enter a unique asset tag.                                        |
| Duplicate email address      | Verify whether the user already has an account.                  |
| Invalid return date          | Select a valid date that is not earlier than the checkout date.  |
| Unable to delete a record    | Check whether existing loans reference the record.               |
| Information fails to load    | Verify your internet connection and refresh the page.            |
| Unexpected application error | Contact an authorized staff member or application administrator. |

### 11.3 Interrupted Operations

If an application error, connection failure, or session expiration occurs while submitting an operation:

1. Record the displayed error message when available.
2. Restore your internet connection if necessary.
3. Sign in again if prompted.
4. Review the affected application record.
5. Confirm whether the original operation completed.
6. Repeat the operation only when necessary.

This is especially important when processing equipment checkouts, returns, account changes, and inventory updates.

Contact an authorized staff member before repeating an operation when the resulting record is uncertain.

## 12. Security and Responsible Usage

### 12.1 Account Security

- Keep account credentials confidential.
- Use strong, unique passwords.
- Never share administrative accounts with unauthorized users.
- Never provide passwords through email, screenshots, or support requests.
- Avoid saving passwords on shared or public computers.
- Use the application's approved web address.
- Report suspected unauthorized account activity promptly.

### 12.2 Session Security

- Log out when finished using the application.
- Always log out before leaving a shared computer.
- Confirm that your authenticated session has ended.
- Avoid leaving authenticated application windows unattended.
- Do not rely on closing a browser tab to terminate an authenticated session.
- Do not share browser cookies, session identifiers, or security tokens.
- Report unexpected account activity or repeated session problems.

If you believe another person has accessed your account, contact an authorized staff member or application administrator promptly.

### 12.3 Responsible Application Usage

- Assign roles appropriate to each user's responsibilities.
- Access only information required for your assigned responsibilities.
- Verify equipment and borrower information before processing loans.
- Document damaged equipment and missing components accurately.
- Review confirmation prompts before deleting records.
- Confirm the result of interrupted operations before submitting them again.
- Report inaccurate equipment, loan, or account information promptly.

## 13. Additional Documentation

### 13.1 Application Documentation

| Document                                              | Description                                                                     |
| ----------------------------------------------------- | ------------------------------------------------------------------------------- |
| [Project README](../README.md)                        | Application overview and installation instructions                              |
| [Application Architecture](architecture.md)           | Technical architecture and application design                                   |
| [Authentication and API Reference](authentication.md) | Technical authentication configuration, session behavior, and API documentation |
| [UI Design System](ui-design-system.md)               | Interface components and visual conventions                                     |
| [Application Screenshots](screenshots/)               | Application interface examples                                                  |

### 13.2 Support

For assistance with account access, equipment availability, loan discrepancies, or application errors, contact an authorized staff member or application administrator.

When reporting an issue, include the following information when applicable.

- A description of the problem.
- The action being performed.
- The affected equipment asset tag.
- The displayed error message.
- Steps to reproduce the issue.
- A screenshot with sensitive information removed.
- The approximate date and time of the problem.
- The browser and device being used.
- Whether the problem occurred during login, logout, or an existing session.
- Whether the problem continued after refreshing the application.

Never include passwords, authentication credentials, browser cookies, session identifiers, security tokens, or other confidential information in a support request.

Remove sensitive account information and unrelated personal information from screenshots before submitting them.

An authorized staff member or application administrator can investigate account access problems without requiring you to disclose your password.

---

**Equipment Rental**

User Guide
