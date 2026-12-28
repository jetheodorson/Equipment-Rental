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
import { formatDate, formatDateTime } from "./utils/dates.mjs";

const STATUSES = ["available", "checked_out", "maintenance", "retired"];

const CONDITIONS = ["excellent", "good", "fair", "poor", "damaged"];

const EMPTY_FORM = {
  name: "",
  asset_tag: "",
  description: "",
  location: "",
  status: "available",
  equipment_condition: "good",
};

// Shared Add/Edit Equipment form
function EquipmentForm({ initialData, equipment, onSave, onCancel, saving }) {
  const isEditing = Boolean(initialData?.id);

  const [formData, setFormData] = useState({
    ...EMPTY_FORM,
    ...initialData,
    name: initialData?.name ?? "",
    asset_tag: initialData?.asset_tag ?? "",
    description: initialData?.description ?? "",
    location: initialData?.location ?? "",
    status: initialData?.status ?? "available",
    equipment_condition: initialData?.equipment_condition ?? "good",
  });

  const [errors, setErrors] = useState({});

  function handleChange(event) {
    const { name, value } = event.target;

    setFormData((previous) => ({
      ...previous,
      [name]: value,
    }));

    setErrors((previous) => ({
      ...previous,
      [name]: "",
    }));
  }

  // Inline validation
  function validate() {
    const nextErrors = {};

    if (!formData.name.trim()) {
      nextErrors.name = "Equipment name is required.";
    } else if (formData.name.trim().length > 150) {
      nextErrors.name = "Equipment name cannot exceed 150 characters.";
    }

    if (!formData.asset_tag.trim()) {
      nextErrors.asset_tag = "Asset tag is required.";
    } else if (formData.asset_tag.trim().length > 100) {
      nextErrors.asset_tag = "Asset tag cannot exceed 100 characters.";
    } else if (
      equipment.some(
        (item) =>
          String(item.id) !== String(initialData?.id) &&
          item.asset_tag?.trim().toLowerCase() ===
            formData.asset_tag.trim().toLowerCase(),
      )
    ) {
      nextErrors.asset_tag = "This asset tag is already in use.";
    }

    if (formData.location.trim().length > 150) {
      nextErrors.location = "Location cannot exceed 150 characters.";
    }

    if (!STATUSES.includes(formData.status)) {
      nextErrors.status = "Select a valid status.";
    }

    if (!CONDITIONS.includes(formData.equipment_condition)) {
      nextErrors.equipment_condition = "Select a valid condition.";
    }

    setErrors(nextErrors);

    return Object.keys(nextErrors).length === 0;
  }

  function handleSubmit(event) {
    event.preventDefault();

    if (saving || !validate()) return;

    onSave({
      name: formData.name.trim(),
      asset_tag: formData.asset_tag.trim(),
      description: formData.description.trim(),
      location: formData.location.trim(),
      status: formData.status,
      equipment_condition: formData.equipment_condition,

      // Preserve the latest stored status when editing unrelated fields.
      // Inventory availability may reflect an active loan or subsequent
      // checkout and return operations.
      ...(isEditing && formData.status === initialData.status
        ? { preserve_status: true }
        : {}),

      // Preserve the latest equipment condition when staff have not
      // intentionally changed it, including concurrent return outcomes.
      ...(isEditing &&
      formData.equipment_condition === initialData.equipment_condition
        ? { preserve_condition: true }
        : {}),
    });
  }

  // Shared input properties
  function fieldProps(name) {
    const id = `equipment-${name}`;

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
      <h2>{isEditing ? "Edit Equipment" : "Add Equipment"}</h2>

      <p className="page-description">
        {isEditing
          ? "Update the equipment information."
          : "Add a new item to the equipment inventory."}
      </p>

      <form
        className="data-form dashboard-section"
        onSubmit={handleSubmit}
        noValidate
      >
        {/* Equipment Name */}
        <FormField
          label="Equipment Name"
          id="equipment-name"
          required
          error={errors.name}
        >
          <input
            {...fieldProps("name")}
            type="text"
            placeholder="Enter equipment name"
            maxLength={150}
            required
          />
        </FormField>

        {/* Asset Tag */}
        <FormField
          label="Asset Tag"
          id="equipment-asset_tag"
          required
          error={errors.asset_tag}
        >
          <input
            {...fieldProps("asset_tag")}
            type="text"
            placeholder="Enter asset tag"
            maxLength={100}
            required
          />

          <p className="field-help">
            Each equipment item must have a unique asset tag.
          </p>
        </FormField>

        {/* Location */}
        <FormField
          label="Location"
          id="equipment-location"
          error={errors.location}
        >
          <input
            {...fieldProps("location")}
            type="text"
            placeholder="Enter equipment location"
            maxLength={150}
          />
        </FormField>

        {/* Status */}
        <FormField
          label="Status"
          id="equipment-status"
          required
          error={errors.status}
        >
          <select {...fieldProps("status")} required>
            {STATUSES.map((status) => (
              <option key={status} value={status}>
                {formatDisplay(status)}
              </option>
            ))}
          </select>
        </FormField>

        {/* Equipment Condition */}
        <FormField
          label="Condition"
          id="equipment-equipment_condition"
          required
          error={errors.equipment_condition}
        >
          <select {...fieldProps("equipment_condition")} required>
            {CONDITIONS.map((condition) => (
              <option key={condition} value={condition}>
                {formatDisplay(condition)}
              </option>
            ))}
          </select>
        </FormField>

        {/* Description */}
        <FormField
          label="Description"
          id="equipment-description"
          error={errors.description}
        >
          <textarea
            {...fieldProps("description")}
            placeholder="Enter equipment description"
            rows={5}
          />
        </FormField>

        {/* Form Actions */}
        <div className="form-actions">
          <button type="submit" className="btn btn-primary" disabled={saving}>
            {saving
              ? "Saving..."
              : isEditing
                ? "Save Changes"
                : "Add Equipment"}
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

// Individual equipment loan history
function EquipmentLoanHistory({ equipmentId }) {
  const [loans, setLoans] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    let cancelled = false;

    async function loadHistory() {
      setLoading(true);
      setError("");
      setLoans([]);

      try {
        const data = await api(`/equipment/${equipmentId}/history`);

        if (!cancelled) {
          setLoans(data);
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
  }, [equipmentId]);

  const activeLoans = loans.filter((loan) => loan.return_date == null).length;

  const returnedLoans = loans.length - activeLoans;

  return (
    <section className="dashboard-section">
      <h2>Loan History</h2>

      <p className="page-description">
        Checkout and return records for this equipment.
      </p>

      <div className="dashboard-section">
        {loading ? (
          <LoadingState>Loading equipment loan history...</LoadingState>
        ) : error ? (
          <Message type="error">{error}</Message>
        ) : (
          <>
            {/* Loan Statistics */}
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

            {/* Loan History Table */}
            <div className="dashboard-section">
              <DataTable
                isEmpty={loans.length === 0}
                emptyMessage="No loan history found for this equipment."
              >
                <thead>
                  <tr>
                    <th scope="col">Borrower</th>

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
                  {loans.map((loan) => {
                    const returned = loan.return_date != null;

                    return (
                      <tr key={loan.id}>
                        <td>{loan.borrower_name || "Unknown borrower"}</td>

                        <td className="cell-date">
                          {formatDateTime(
                            loan.checkout_date,
                            formatDisplay(null),
                          )}
                        </td>

                        <td className="cell-date">
                          {formatDate(loan.due_date, formatDisplay(null))}
                        </td>

                        <td className="cell-date">
                          {formatDateTime(loan.return_date, "Not returned")}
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

// Individual equipment details
function EquipmentDetails({
  item,
  onBack,
  onEdit,
  onDelete,
  saving,
  canManageEquipment,
  canDeleteEquipment,
  canViewHistory,
}) {
  return (
    <>
      <button
        type="button"
        className="btn btn-secondary"
        onClick={onBack}
        disabled={saving}
      >
        ← Back to Equipment
      </button>

      <section className="dashboard-section">
        <h2>Equipment Details</h2>

        <DataTable>
          <tbody>
            <tr>
              <th scope="row">Equipment Name</th>
              <td>{item.name}</td>
            </tr>

            <tr>
              <th scope="row">Asset Tag</th>
              <td>{item.asset_tag}</td>
            </tr>

            <tr>
              <th scope="row">Location</th>

              <td className={!item.location ? "cell-muted" : undefined}>
                {item.location || formatDisplay(null)}
              </td>
            </tr>

            <tr>
              <th scope="row">Status</th>

              <td>
                <StatusBadge status={item.status} />
              </td>
            </tr>

            <tr>
              <th scope="row">Condition</th>

              <td>{formatDisplay(item.equipment_condition)}</td>
            </tr>

            <tr>
              <th scope="row">Description</th>

              <td className={!item.description ? "cell-muted" : undefined}>
                {item.description || formatDisplay(null)}
              </td>
            </tr>
          </tbody>
        </DataTable>

        {/* Staff and Department Lead Actions */}
        {(canManageEquipment || canDeleteEquipment) && (
          <div className="form-actions">
            {canManageEquipment && (
              <button
                type="button"
                className="btn btn-primary"
                onClick={() => onEdit(item)}
                disabled={saving}
              >
                Edit Equipment
              </button>
            )}

            {canDeleteEquipment && (
              <button
                type="button"
                className="btn btn-danger"
                onClick={() => onDelete(item)}
                disabled={saving}
              >
                Delete Equipment
              </button>
            )}
          </div>
        )}
      </section>

      {/* Loan history is not available to borrowers */}
      {canViewHistory && (
        <EquipmentLoanHistory key={item.id} equipmentId={item.id} />
      )}
    </>
  );
}

// Main Equipment page
export default function Equipment() {
  const navigate = useNavigate();
  const { equipmentId } = useParams();

  // Authentication through the shared application context.
  const { user } = useUser();
  const role = user?.role;

  // Equipment data
  const [equipment, setEquipment] = useState([]);

  // Search and filters
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [conditionFilter, setConditionFilter] = useState("all");

  // Add/Edit form
  const [formMode, setFormMode] = useState(null);
  const [editingItem, setEditingItem] = useState(null);

  // Confirmation dialog
  const [deleteTarget, setDeleteTarget] = useState(null);

  // Loading and feedback
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");

  // Role-based permissions
  const isBorrower = role === "borrower";

  const canViewEquipment =
    role === "borrower" || role === "lab_staff" || role === "department_lead";

  const canManageEquipment = role === "lab_staff" || role === "department_lead";

  const canDeleteEquipment = canManageEquipment;

  const canViewHistory = role === "lab_staff" || role === "department_lead";

  // Load equipment using the authenticated application context.
  useEffect(() => {
    let cancelled = false;

    async function loadPage() {
      setLoading(true);
      setError("");

      try {
        if (!canViewEquipment) {
          throw new Error("You do not have permission to view equipment.");
        }

        const data = await api("/equipment");

        if (!cancelled) {
          setEquipment(data);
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
  }, [canViewEquipment, user?.id, role]);

  // Reset form when changing routes
  useEffect(() => {
    setFormMode(null);
    setEditingItem(null);
    setDeleteTarget(null);
  }, [equipmentId]);

  // Selected equipment
  const selectedEquipment = equipment.find(
    (item) => String(item.id) === equipmentId,
  );

  // Equipment statistics
  const availableEquipment = equipment.filter(
    (item) => item.status === "available",
  ).length;

  const checkedOutEquipment = equipment.filter(
    (item) => item.status === "checked_out",
  ).length;

  const maintenanceEquipment = equipment.filter(
    (item) => item.status === "maintenance",
  ).length;

  const retiredEquipment = equipment.filter(
    (item) => item.status === "retired",
  ).length;

  // Search and filter equipment
  const filteredEquipment = equipment.filter((item) => {
    const query = search.trim().toLowerCase();

    const matchesSearch = [
      item.name,
      item.asset_tag,
      item.description,
      item.location,
    ].some((value) =>
      String(value ?? "")
        .toLowerCase()
        .includes(query),
    );

    const matchesStatus =
      statusFilter === "all" || item.status === statusFilter;

    const matchesCondition =
      conditionFilter === "all" || item.equipment_condition === conditionFilter;

    return matchesSearch && matchesStatus && matchesCondition;
  });

  function clearFeedback() {
    setError("");
    setMessage("");
  }

  // Open Add Equipment form
  function handleAdd() {
    if (!canManageEquipment || saving) return;

    clearFeedback();
    setEditingItem(null);
    setFormMode("add");
  }

  // Open Edit Equipment form
  function handleEdit(item) {
    if (!canManageEquipment || saving) return;

    clearFeedback();
    setEditingItem(item);
    setFormMode("edit");
  }

  // Close form
  function handleCancel() {
    setFormMode(null);
    setEditingItem(null);
    setError("");
  }

  // Shared Add/Edit handler
  async function handleSave(formData) {
    if (!canManageEquipment || saving) return;

    if (formMode !== "add" && formMode !== "edit") {
      return;
    }

    if (formMode === "edit" && !editingItem) {
      return;
    }

    setSaving(true);
    clearFeedback();

    let mutationSucceeded = false;

    try {
      if (formMode === "edit") {
        await api(`/equipment/${editingItem.id}`, {
          method: "PUT",
          body: formData,
        });

        setMessage("Equipment updated successfully!");
      } else {
        await api("/equipment", {
          method: "POST",
          body: formData,
        });

        setMessage("Equipment added successfully!");
      }

      mutationSucceeded = true;

      setFormMode(null);
      setEditingItem(null);

      // Refresh equipment inventory
      const data = await api("/equipment");

      setEquipment(data);
    } catch (error) {
      setError(
        mutationSucceeded
          ? "Equipment was saved, but the inventory could not be refreshed. Please reload the page."
          : error.message,
      );
    } finally {
      setSaving(false);
    }
  }

  // Open shared confirmation dialog
  function handleDelete(item) {
    if (!canDeleteEquipment || saving) return;

    clearFeedback();
    setDeleteTarget(item);
  }

  // Perform deletion after confirmation
  async function handleConfirmDelete() {
    if (!canDeleteEquipment || !deleteTarget || saving) {
      return;
    }

    const target = deleteTarget;

    setDeleteTarget(null);
    setSaving(true);
    clearFeedback();

    try {
      await api(`/equipment/${target.id}`, {
        method: "DELETE",
      });

      setEquipment((previous) =>
        previous.filter((item) => item.id !== target.id),
      );

      setMessage("Equipment deleted successfully!");

      if (equipmentId) {
        navigate("/equipment");
      }
    } catch (error) {
      setError(error.message);
    } finally {
      setSaving(false);
    }
  }

  // Open individual equipment details
  function handleViewDetails(item) {
    if (saving) return;

    clearFeedback();
    navigate(`/equipment/${item.id}`);
  }

  // Return to inventory
  function handleBack() {
    clearFeedback();
    navigate("/view-equipment");
  }

  // Reset search and filters
  function handleClearFilters() {
    setSearch("");
    setStatusFilter("all");
    setConditionFilter("all");
  }

  // Loading state
  if (loading) {
    return (
      <div className="page-container">
        <PageHeader title="Equipment" />

        <LoadingState>Loading equipment...</LoadingState>
      </div>
    );
  }

  // Unauthorized
  if (!canViewEquipment) {
    return (
      <div className="page-container">
        <PageHeader title="Equipment" />

        <Message type="error">
          {error || "You do not have permission to view equipment."}
        </Message>
      </div>
    );
  }

  return (
    <div className="page-container">
      {/* Shared Page Header */}
      <PageHeader
        title={isBorrower ? "Equipment Inventory" : "Equipment Management"}
        description={
          isBorrower
            ? "Browse equipment, availability, and condition."
            : "Manage equipment inventory, availability, and loan history."
        }
      >
        {canManageEquipment && !equipmentId && !formMode && (
          <button
            type="button"
            className="btn btn-primary"
            onClick={handleAdd}
            disabled={saving}
          >
            + Add Equipment
          </button>
        )}
      </PageHeader>

      {/* Shared Feedback Messages */}
      {error && <Message type="error">{error}</Message>}

      {message && <Message type="success">{message}</Message>}

      {formMode && canManageEquipment ? (
        // Add/Edit Equipment Form
        <EquipmentForm
          key={editingItem?.id ?? "new"}
          initialData={editingItem}
          equipment={equipment}
          onSave={handleSave}
          onCancel={handleCancel}
          saving={saving}
        />
      ) : equipmentId ? (
        // Individual Equipment Details
        selectedEquipment ? (
          <EquipmentDetails
            key={selectedEquipment.id}
            item={selectedEquipment}
            onBack={handleBack}
            onEdit={handleEdit}
            onDelete={handleDelete}
            saving={saving}
            canManageEquipment={canManageEquipment}
            canDeleteEquipment={canDeleteEquipment}
            canViewHistory={canViewHistory}
          />
        ) : (
          <>
            <EmptyState>Equipment not found.</EmptyState>

            <div className="form-actions">
              <button
                type="button"
                className="btn btn-secondary"
                onClick={handleBack}
              >
                Back to Equipment
              </button>
            </div>
          </>
        )
      ) : (
        <>
          {/* Equipment Statistics */}
          <div className="dashboard-stats">
            <div className="dashboard-stat">
              <span>Total Equipment</span>
              <strong>{equipment.length}</strong>
            </div>

            <div className="dashboard-stat">
              <span>Available</span>
              <strong>{availableEquipment}</strong>
            </div>

            <div className="dashboard-stat">
              <span>Checked Out</span>
              <strong>{checkedOutEquipment}</strong>
            </div>

            <div className="dashboard-stat">
              <span>Maintenance</span>
              <strong>{maintenanceEquipment}</strong>
            </div>

            <div className="dashboard-stat">
              <span>Retired</span>
              <strong>{retiredEquipment}</strong>
            </div>
          </div>

          <section className="dashboard-section">
            <h2>Equipment</h2>

            {/* Search and Filters */}
            <div className="loan-filters">
              {/* Search */}
              <FormField label="Search Equipment" id="equipment-search">
                <input
                  id="equipment-search"
                  type="search"
                  className="form-control"
                  placeholder="Search equipment..."
                  value={search}
                  onChange={(event) => setSearch(event.target.value)}
                />
              </FormField>

              {/* Status Filter */}
              <FormField label="Status" id="equipment-status-filter">
                <select
                  id="equipment-status-filter"
                  className="form-control"
                  value={statusFilter}
                  onChange={(event) => setStatusFilter(event.target.value)}
                >
                  <option value="all">All Statuses</option>

                  {STATUSES.map((status) => (
                    <option key={status} value={status}>
                      {formatDisplay(status)}
                    </option>
                  ))}
                </select>
              </FormField>

              {/* Condition Filter */}
              <FormField label="Condition" id="equipment-condition-filter">
                <select
                  id="equipment-condition-filter"
                  className="form-control"
                  value={conditionFilter}
                  onChange={(event) => setConditionFilter(event.target.value)}
                >
                  <option value="all">All Conditions</option>

                  {CONDITIONS.map((condition) => (
                    <option key={condition} value={condition}>
                      {formatDisplay(condition)}
                    </option>
                  ))}
                </select>
              </FormField>

              {/* Clear Filters */}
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

            {/* Results Count */}
            <p className="cell-muted">
              Showing {filteredEquipment.length} of {equipment.length} equipment
              items
            </p>

            {/* Equipment Inventory Table */}
            <DataTable
              isEmpty={filteredEquipment.length === 0}
              emptyMessage="No equipment found."
            >
              <thead>
                <tr>
                  <th scope="col">Equipment Name</th>
                  <th scope="col">Asset Tag</th>
                  <th scope="col">Location</th>
                  <th scope="col">Status</th>
                  <th scope="col">Condition</th>

                  <th scope="col" className="cell-actions">
                    Actions
                  </th>
                </tr>
              </thead>

              <tbody>
                {filteredEquipment.map((item) => (
                  <tr key={item.id}>
                    {/* Equipment Name */}
                    <td>{item.name}</td>

                    {/* Asset Tag */}
                    <td>{item.asset_tag}</td>

                    {/* Location */}
                    <td className={!item.location ? "cell-muted" : undefined}>
                      {item.location || formatDisplay(null)}
                    </td>

                    {/* Status */}
                    <td>
                      <StatusBadge status={item.status} />
                    </td>

                    {/* Condition */}
                    <td>{formatDisplay(item.equipment_condition)}</td>

                    {/* Actions */}
                    <td className="cell-actions">
                      <div className="row-actions">
                        <button
                          type="button"
                          className="btn btn-secondary"
                          onClick={() => handleViewDetails(item)}
                          disabled={saving}
                        >
                          View
                        </button>

                        {canManageEquipment && (
                          <button
                            type="button"
                            className="btn btn-secondary"
                            onClick={() => handleEdit(item)}
                            disabled={saving}
                          >
                            Edit
                          </button>
                        )}

                        {canDeleteEquipment && (
                          <button
                            type="button"
                            className="btn btn-danger"
                            onClick={() => handleDelete(item)}
                            disabled={saving}
                          >
                            Delete
                          </button>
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

      {/* Shared Confirmation Dialog */}
      <ConfirmDialog
        open={Boolean(deleteTarget)}
        title="Delete Equipment"
        message={
          deleteTarget
            ? `Are you sure you want to delete ${deleteTarget.name} (${deleteTarget.asset_tag})?`
            : ""
        }
        confirmLabel="Delete Equipment"
        onConfirm={handleConfirmDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  );
}
