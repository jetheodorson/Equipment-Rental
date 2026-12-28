import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";

import { api } from "./api";
import { useUser } from "./context/UserContext";

import ConfirmDialog from "./components/ConfirmDialog";
import DataTable from "./components/DataTable";
import { Message, LoadingState, EmptyState } from "./components/Feedback";
import FormField from "./components/FormField";
import PageHeader from "./components/PageHeader";
import StatusBadge from "./components/StatusBadge";

import { formatDisplay } from "./utils/formatDisplay.mjs";
import { formatDate } from "./utils/dates.mjs";

import {
  findEquipment,
  sortLoansByCheckoutDate,
} from "./utils/loanDisplay.mjs";

const ROLES = ["borrower", "lab_staff", "department_lead"];

const EMPTY_FORM = {
  name: "",
  email: "",
  password: "",
  role: "borrower",
  is_active: true,
};

function isActive(value) {
  return value === true || Number(value) === 1;
}

// Shared Add/Edit User form
function UserForm({
  initialData,
  users,
  onSave,
  onCancel,
  saving,
  canAssignStaff,
}) {
  const isEditing = Boolean(initialData?.id);
  const assignableRoles = canAssignStaff ? ROLES : ["borrower"];

  const [formData, setFormData] = useState({
    ...EMPTY_FORM,
    ...initialData,
    password: "",
    is_active: isEditing ? isActive(initialData.is_active) : true,
  });

  const [errors, setErrors] = useState({});

  function handleChange(event) {
    const { name, value, type, checked } = event.target;

    setFormData((previous) => ({
      ...previous,
      [name]: type === "checkbox" ? checked : value,
    }));

    setErrors((previous) => ({
      ...previous,
      [name]: "",
    }));
  }

  function validate() {
    const nextErrors = {};

    if (!formData.name.trim()) {
      nextErrors.name = "Name is required.";
    } else if (formData.name.trim().length > 100) {
      nextErrors.name = "Name cannot exceed 100 characters.";
    }

    if (!formData.email.trim()) {
      nextErrors.email = "Email is required.";
    } else if (formData.email.trim().length > 255) {
      nextErrors.email = "Email cannot exceed 255 characters.";
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.email.trim())) {
      nextErrors.email = "Enter a valid email address.";
    } else if (
      users.some(
        (user) =>
          String(user.id) !== String(initialData?.id) &&
          user.email?.trim().toLowerCase() ===
            formData.email.trim().toLowerCase(),
      )
    ) {
      nextErrors.email = "This email is already in use.";
    }

    if (!isEditing && !formData.password.trim()) {
      nextErrors.password = "Password is required.";
    } else if (
      !isEditing &&
      new TextEncoder().encode(formData.password).length > 72
    ) {
      nextErrors.password = "Password cannot exceed 72 bytes.";
    }

    if (!assignableRoles.includes(formData.role)) {
      nextErrors.role = "Select a valid role.";
    }

    setErrors(nextErrors);

    return Object.keys(nextErrors).length === 0;
  }

  function handleSubmit(event) {
    event.preventDefault();

    if (saving || !validate()) return;

    const payload = {
      name: formData.name.trim(),
      email: formData.email.trim(),
      role: formData.role,
    };

    if (isEditing) {
      payload.is_active = formData.is_active;
    } else {
      payload.password = formData.password;
    }

    onSave(payload);
  }

  function fieldProps(name) {
    const id = `user-${name}`;

    return {
      id,
      name,
      className: "form-control",
      value: formData[name],
      onChange: handleChange,
      disabled: saving,
      "aria-invalid": Boolean(errors[name]),
      "aria-describedby": errors[name] ? `${id}-error` : undefined,
    };
  }

  return (
    <section>
      <h2>{isEditing ? "Edit User" : "Add User"}</h2>

      <p className="page-description">
        {isEditing
          ? "Update the user's account information."
          : "Create a new equipment checkout account."}
      </p>

      <form
        className="data-form dashboard-section"
        onSubmit={handleSubmit}
        noValidate
      >
        <FormField
          label="Full Name"
          id="user-name"
          required
          error={errors.name}
        >
          <input
            {...fieldProps("name")}
            type="text"
            placeholder="Enter full name"
            autoComplete="name"
            required
          />
        </FormField>

        <FormField
          label="Email Address"
          id="user-email"
          required
          error={errors.email}
        >
          <input
            {...fieldProps("email")}
            type="email"
            placeholder="Enter email address"
            autoComplete="email"
            required
          />
        </FormField>

        {!isEditing && (
          <FormField
            label="Password"
            id="user-password"
            required
            error={errors.password}
          >
            <input
              {...fieldProps("password")}
              type="password"
              placeholder="Enter password"
              autoComplete="new-password"
              required
            />
          </FormField>
        )}

        <FormField label="Role" id="user-role" required error={errors.role}>
          <select {...fieldProps("role")} required>
            {assignableRoles.map((role) => (
              <option key={role} value={role}>
                {formatDisplay(role)}
              </option>
            ))}
          </select>
        </FormField>

        {isEditing && (
          <FormField label="Account Status" id="user-is_active">
            <select
              id="user-is_active"
              className="form-control"
              name="is_active"
              value={formData.is_active ? "1" : "0"}
              disabled={saving}
              onChange={(event) =>
                setFormData((previous) => ({
                  ...previous,
                  is_active: event.target.value === "1",
                }))
              }
            >
              <option value="1">Active</option>
              <option value="0">Inactive</option>
            </select>

            <p className="field-help">
              Inactive accounts should not be allowed to log in.
            </p>
          </FormField>
        )}

        <div className="form-actions">
          <button type="submit" className="btn btn-primary" disabled={saving}>
            {saving ? "Saving..." : isEditing ? "Save Changes" : "Create User"}
          </button>

          <button
            type="button"
            className="btn btn-secondary"
            onClick={onCancel}
            disabled={saving}
          >
            Cancel
          </button>
        </div>
      </form>
    </section>
  );
}

// Individual user loan history
function UserLoanHistory({ userId }) {
  const [loans, setLoans] = useState([]);
  const [equipment, setEquipment] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    let cancelled = false;

    async function loadHistory() {
      setLoading(true);
      setError("");
      setLoans([]);
      setEquipment([]);

      try {
        const [loansData, equipmentData] = await Promise.all([
          api(`/loans/borrower/history/${userId}`),
          api("/equipment"),
        ]);

        if (!cancelled) {
          setLoans(loansData);
          setEquipment(equipmentData);
        }
      } catch (error) {
        if (!cancelled) {
          setError(error.message);
        }
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
      }
    }

    loadHistory();

    return () => {
      cancelled = true;
    };
  }, [userId]);

  const sortedLoans = sortLoansByCheckoutDate(loans);

  const activeLoans = loans.filter((loan) => loan.return_date == null).length;

  const returnedLoans = loans.length - activeLoans;

  return (
    <section className="dashboard-section">
      <h2>Loan History</h2>

      <p className="page-description">
        Equipment checkout and return records for this user.
      </p>

      <div className="dashboard-section">
        {loading ? (
          <LoadingState>Loading loan history...</LoadingState>
        ) : error ? (
          <Message type="error">{error}</Message>
        ) : (
          <>
            <div className="dashboard-stats">
              <div className="dashboard-stat">
                <span>Total Loans</span>
                <strong>{loans.length}</strong>
              </div>

              <div className="dashboard-stat">
                <span>Active Loans</span>
                <strong>{activeLoans}</strong>
              </div>

              <div className="dashboard-stat">
                <span>Returned</span>
                <strong>{returnedLoans}</strong>
              </div>
            </div>

            <div className="dashboard-section">
              <DataTable
                isEmpty={sortedLoans.length === 0}
                emptyMessage="User does not have any loan history."
              >
                <thead>
                  <tr>
                    <th scope="col">Equipment</th>
                    <th scope="col">Asset Tag</th>
                    <th scope="col" className="cell-date">
                      Checkout Date
                    </th>
                    <th scope="col" className="cell-date">
                      Due Date
                    </th>
                    <th scope="col" className="cell-date">
                      Return Date
                    </th>
                    <th scope="col">Return Condition</th>
                    <th scope="col">Status</th>
                  </tr>
                </thead>

                <tbody>
                  {sortedLoans.map((loan) => {
                    const item = findEquipment(equipment, loan.equipment_id);

                    const returned = loan.return_date != null;

                    return (
                      <tr key={loan.id}>
                        <td className={!item?.name ? "cell-muted" : undefined}>
                          {item?.name || formatDisplay(null)}
                        </td>

                        <td
                          className={
                            !item?.asset_tag ? "cell-muted" : undefined
                          }
                        >
                          {item?.asset_tag || formatDisplay(null)}
                        </td>

                        <td className="cell-date">
                          {formatDate(loan.checkout_date, formatDisplay(null))}
                        </td>

                        <td className="cell-date">
                          {formatDate(loan.due_date, formatDisplay(null))}
                        </td>

                        <td className="cell-date">
                          {formatDate(loan.return_date, "Not returned")}
                        </td>

                        <td>{formatDisplay(loan.return_condition)}</td>

                        <td>
                          <StatusBadge
                            status={returned ? "returned" : "active"}
                          />
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </DataTable>
            </div>
          </>
        )}
      </div>
    </section>
  );
}

// Individual user details
function UserDetails({
  user,
  onBack,
  onEdit,
  onDelete,
  saving,
  canManage,
  canDelete,
}) {
  return (
    <>
      <button
        type="button"
        className="btn btn-secondary"
        onClick={onBack}
        disabled={saving}
      >
        ← Back to Users
      </button>

      <section className="dashboard-section">
        <h2>User Details</h2>

        <DataTable>
          <tbody>
            <tr>
              <th scope="row">Full Name</th>
              <td>{user.name}</td>
            </tr>

            <tr>
              <th scope="row">Email Address</th>
              <td>{user.email}</td>
            </tr>

            <tr>
              <th scope="row">Role</th>
              <td>{formatDisplay(user.role)}</td>
            </tr>

            <tr>
              <th scope="row">Account Status</th>
              <td>
                <StatusBadge
                  status={isActive(user.is_active) ? "active" : "inactive"}
                />
              </td>
            </tr>
          </tbody>
        </DataTable>

        {canManage && (
          <div className="form-actions">
            <button
              type="button"
              className="btn btn-primary"
              onClick={() => onEdit(user)}
              disabled={saving}
            >
              Edit User
            </button>

            <button
              type="button"
              className="btn btn-danger"
              onClick={() => onDelete(user)}
              disabled={saving || !canDelete}
              title={
                !canDelete ? "You cannot delete your own account" : undefined
              }
            >
              Delete User
            </button>
          </div>
        )}
      </section>

      <UserLoanHistory key={user.id} userId={user.id} />
    </>
  );
}

// Main User Management page
export default function Users() {
  const navigate = useNavigate();
  const { userId } = useParams();

  // Authentication through the shared application context.
  const { user: currentUser, setUser } = useUser();
  const role = currentUser?.role;
  const currentUserId = currentUser?.id;
  const [users, setUsers] = useState([]);

  const [search, setSearch] = useState("");
  const [roleFilter, setRoleFilter] = useState("all");
  const [statusFilter, setStatusFilter] = useState("all");

  const [formMode, setFormMode] = useState(null);
  const [editingUser, setEditingUser] = useState(null);

  const [deleteTarget, setDeleteTarget] = useState(null);

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");

  const canManageUsers = ["lab_staff", "department_lead"].includes(role);
  const canAssignStaff = role === "department_lead";
  const canManageAccount = (user) => canAssignStaff || user.role === "borrower";
  const canDeleteAccount = (user) =>
    currentUserId != null && String(user.id) !== String(currentUserId);

  // Load users using the authenticated application context.
  useEffect(() => {
    let cancelled = false;

    async function loadPage() {
      setLoading(true);
      setError("");

      try {
        if (!canManageUsers) {
          throw new Error("You do not have permission to manage users.");
        }

        const data = await api("/users");

        if (!cancelled) {
          setUsers(data);
        }
      } catch (error) {
        if (!cancelled) {
          setError(error.message);
        }
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
      }
    }

    loadPage();

    return () => {
      cancelled = true;
    };
  }, [canManageUsers, currentUserId, role]);

  // Reset form when changing routes
  useEffect(() => {
    setFormMode(null);
    setEditingUser(null);
    setDeleteTarget(null);
  }, [userId]);

  const selectedUser = users.find((user) => String(user.id) === userId);

  const activeUsers = users.filter((user) => isActive(user.is_active)).length;

  const inactiveUsers = users.length - activeUsers;

  // Search and filter users
  const filteredUsers = users.filter((user) => {
    const query = search.trim().toLowerCase();

    const matchesSearch = [user.name, user.email].some((value) =>
      String(value ?? "")
        .toLowerCase()
        .includes(query),
    );

    const matchesRole = roleFilter === "all" || user.role === roleFilter;

    const matchesStatus =
      statusFilter === "all" ||
      (statusFilter === "active" && isActive(user.is_active)) ||
      (statusFilter === "inactive" && !isActive(user.is_active));

    return matchesSearch && matchesRole && matchesStatus;
  });

  function clearFeedback() {
    setError("");
    setMessage("");
  }

  function handleAdd() {
    if (!canManageUsers || saving) return;

    clearFeedback();
    setEditingUser(null);
    setFormMode("add");
  }

  function handleEdit(user) {
    if (!canManageUsers || !canManageAccount(user) || saving) return;

    clearFeedback();
    setEditingUser(user);
    setFormMode("edit");
  }

  function handleCancel() {
    setFormMode(null);
    setEditingUser(null);
    setError("");
  }

  async function handleSave(formData) {
    if (!canManageUsers || saving) return;

    if (formMode !== "add" && formMode !== "edit") {
      return;
    }

    if (
      formMode === "edit" &&
      (!editingUser || !canManageAccount(editingUser))
    ) {
      return;
    }

    setSaving(true);
    clearFeedback();

    let mutationSucceeded = false;

    try {
      if (formMode === "edit") {
        await api(`/users/${editingUser.id}`, {
          method: "PUT",
          body: formData,
        });

        setMessage("User updated successfully!");
      } else {
        await api("/users", {
          method: "POST",
          body: formData,
        });

        setMessage("User created successfully!");
      }

      mutationSucceeded = true;

      setFormMode(null);
      setEditingUser(null);

      if (
        formMode === "edit" &&
        String(editingUser.id) === String(currentUserId)
      ) {
        const { name, email, role, is_active } = formData;
        setUser(is_active ? { id: currentUserId, name, email, role } : null);
        // A role change remounts or reloads the protected view via context.
        if (!is_active || role !== currentUser.role) return;
      }

      const data = await api("/users");

      setUsers(data);
    } catch (error) {
      setError(
        mutationSucceeded
          ? "User was saved, but the list could not be refreshed. Please reload the page."
          : error.message,
      );
    } finally {
      setSaving(false);
    }
  }

  // Open the shared confirmation dialog
  function handleDelete(user) {
    if (!canManageUsers || !canManageAccount(user) || saving) return;

    clearFeedback();
    setDeleteTarget(user);
  }

  // Perform deletion after confirmation
  async function handleConfirmDelete() {
    if (
      !canManageUsers ||
      !deleteTarget ||
      !canManageAccount(deleteTarget) ||
      saving
    ) {
      return;
    }

    const target = deleteTarget;

    setDeleteTarget(null);
    setSaving(true);
    clearFeedback();

    try {
      await api(`/users/${target.id}`, {
        method: "DELETE",
      });

      setUsers((previous) => previous.filter((user) => user.id !== target.id));

      setMessage("User deleted successfully!");

      if (userId) {
        navigate("/users");
      }
    } catch (error) {
      setError(error.message);
    } finally {
      setSaving(false);
    }
  }

  function handleViewDetails(user) {
    if (saving) return;

    clearFeedback();
    navigate(`/users/${user.id}`);
  }

  function handleBack() {
    clearFeedback();
    navigate("/view-users");
  }

  function handleClearFilters() {
    setSearch("");
    setRoleFilter("all");
    setStatusFilter("all");
  }

  if (loading) {
    return (
      <div className="page-container">
        <PageHeader title="User Management" />

        <LoadingState>Loading users...</LoadingState>
      </div>
    );
  }

  if (!canManageUsers) {
    return (
      <div className="page-container">
        <PageHeader title="User Management" />

        <Message type="error">
          {error || "You do not have permission to manage users."}
        </Message>
      </div>
    );
  }

  return (
    <div className="page-container">
      <PageHeader
        title="User Management"
        description="Manage user accounts, permissions, and loan history."
      >
        {!userId && !formMode && (
          <button
            type="button"
            className="btn btn-primary"
            onClick={handleAdd}
            disabled={saving}
          >
            + Add User
          </button>
        )}
      </PageHeader>

      {error && <Message type="error">{error}</Message>}

      {message && <Message type="success">{message}</Message>}

      {!canAssignStaff && (
        <p>Only department leads can manage staff accounts.</p>
      )}

      {formMode ? (
        <UserForm
          key={editingUser?.id ?? "new"}
          initialData={editingUser}
          users={users}
          onSave={handleSave}
          onCancel={handleCancel}
          saving={saving}
          canAssignStaff={canAssignStaff}
        />
      ) : userId ? (
        selectedUser ? (
          <UserDetails
            key={selectedUser.id}
            user={selectedUser}
            onBack={handleBack}
            onEdit={handleEdit}
            onDelete={handleDelete}
            saving={saving}
            canManage={canManageAccount(selectedUser)}
            canDelete={canDeleteAccount(selectedUser)}
          />
        ) : (
          <>
            <EmptyState>User not found.</EmptyState>

            <div className="form-actions">
              <button
                type="button"
                className="btn btn-secondary"
                onClick={handleBack}
              >
                Back to Users
              </button>
            </div>
          </>
        )
      ) : (
        <>
          {/* User statistics */}
          <div className="dashboard-stats">
            <div className="dashboard-stat">
              <span>Total Users</span>
              <strong>{users.length}</strong>
            </div>

            <div className="dashboard-stat">
              <span>Active Users</span>
              <strong>{activeUsers}</strong>
            </div>

            <div className="dashboard-stat">
              <span>Inactive Users</span>
              <strong>{inactiveUsers}</strong>
            </div>
          </div>

          <section className="dashboard-section">
            <h2>Users</h2>

            {/* Search and filters */}
            <div className="loan-filters">
              <FormField label="Search Users" id="user-search">
                <input
                  id="user-search"
                  type="search"
                  className="form-control"
                  placeholder="Search name or email..."
                  value={search}
                  onChange={(event) => setSearch(event.target.value)}
                />
              </FormField>

              <FormField label="Role" id="user-role-filter">
                <select
                  id="user-role-filter"
                  className="form-control"
                  value={roleFilter}
                  onChange={(event) => setRoleFilter(event.target.value)}
                >
                  <option value="all">All Roles</option>

                  {ROLES.map((role) => (
                    <option key={role} value={role}>
                      {formatDisplay(role)}
                    </option>
                  ))}
                </select>
              </FormField>

              <FormField label="Status" id="user-status-filter">
                <select
                  id="user-status-filter"
                  className="form-control"
                  value={statusFilter}
                  onChange={(event) => setStatusFilter(event.target.value)}
                >
                  <option value="all">All Statuses</option>
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
              </FormField>

              <div className="form-actions">
                <button
                  type="button"
                  className="btn btn-secondary"
                  onClick={handleClearFilters}
                >
                  Clear Filters
                </button>
              </div>
            </div>

            <p className="cell-muted">
              Showing {filteredUsers.length} of {users.length} users
            </p>

            {/* User table */}
            <DataTable
              isEmpty={filteredUsers.length === 0}
              emptyMessage="No users found."
            >
              <thead>
                <tr>
                  <th scope="col">Name</th>
                  <th scope="col">Email</th>
                  <th scope="col">Role</th>
                  <th scope="col">Status</th>
                  <th scope="col" className="cell-actions">
                    Actions
                  </th>
                </tr>
              </thead>

              <tbody>
                {filteredUsers.map((user) => (
                  <tr key={user.id}>
                    <td>{user.name}</td>

                    <td>{user.email}</td>

                    <td>{formatDisplay(user.role)}</td>

                    <td>
                      <StatusBadge
                        status={
                          isActive(user.is_active) ? "active" : "inactive"
                        }
                      />
                    </td>

                    <td className="cell-actions">
                      <div className="row-actions">
                        <button
                          type="button"
                          className="btn btn-secondary"
                          onClick={() => handleViewDetails(user)}
                          disabled={saving}
                        >
                          View
                        </button>

                        {canManageAccount(user) && (
                          <>
                            <button
                              type="button"
                              className="btn btn-secondary"
                              onClick={() => handleEdit(user)}
                              disabled={saving}
                            >
                              Edit
                            </button>

                            <button
                              type="button"
                              className="btn btn-danger"
                              onClick={() => handleDelete(user)}
                              disabled={saving || !canDeleteAccount(user)}
                              title={
                                !canDeleteAccount(user)
                                  ? "You cannot delete your own account"
                                  : undefined
                              }
                            >
                              Delete
                            </button>
                          </>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </DataTable>
          </section>
        </>
      )}

      {/* Shared confirmation dialog */}
      <ConfirmDialog
        open={Boolean(deleteTarget)}
        title="Delete User"
        message={
          deleteTarget
            ? `Are you sure you want to delete ${deleteTarget.name} (${deleteTarget.email})?`
            : ""
        }
        confirmLabel="Delete User"
        onConfirm={handleConfirmDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  );
}
