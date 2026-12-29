import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "./api";
import DataTable from "./components/DataTable";
import { LoadingState, Message } from "./components/Feedback";
import FormField from "./components/FormField";
import PageHeader from "./components/PageHeader";
import StatusBadge from "./components/StatusBadge";
import { formatDate } from "./utils/dates.mjs";

export default function Loans() {
  const [loans, setLoans] = useState(null);
  const [view, setView] = useState("active");
  const [selectedLoan, setSelectedLoan] = useState(null);
  const [condition, setCondition] = useState("");
  const [conditionNotes, setConditionNotes] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  useEffect(() => {
    let cancelled = false;
    api("/loans")
      .then((data) => {
        if (!cancelled) setLoans(data);
      })
      .catch((err) => {
        if (!cancelled) setError(err.message);
      });
    return () => {
      cancelled = true;
    };
  }, []);

  async function handleCheckIn(event) {
    event.preventDefault();
    if (!selectedLoan || !condition || submitting) return;
    setSubmitting(true);
    setError("");
    setSuccess("");

    try {
      await api(`/loans/${selectedLoan.id}/return`, {
        method: "PATCH",
        body: { condition, conditionNotes },
      });
      window.dispatchEvent(new Event("loan-returned"));
      setSelectedLoan(null);
      setCondition("");
      setConditionNotes("");
      setSuccess("Equipment checked in successfully.");
      try {
        setLoans(await api("/loans"));
      } catch (refreshError) {
        setLoans(null);
        setError(
          `Check-in succeeded, but loans could not be refreshed: ${refreshError.message}. Reload the page.`,
        );
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setSubmitting(false);
    }
  }

  const visibleLoans = loans?.filter((loan) => {
    if (view === "all") return true;
    if (view === "overdue") return loan.status === "overdue";
    return loan.status !== "returned";
  });

  return (
    <main className="page-container">
      <PageHeader title="Loans" description="Review loans and process returns.">
        <Link className="btn btn-primary" to="/checkout-equipment">
          New Checkout
        </Link>
      </PageHeader>
      {success && <Message>{success}</Message>}
      {error && <Message type="error">{error}</Message>}
      {!loans && !error && <LoadingState>Loading loans...</LoadingState>}
      {loans && (
        <>
          <div className="loan-filters" aria-label="Loan views">
            {["active", "overdue", "all"].map((option) => (
              <button
                key={option}
                type="button"
                className={
                  view === option ? "btn btn-primary" : "btn btn-secondary"
                }
                aria-pressed={view === option}
                onClick={() => setView(option)}
              >
                {option.charAt(0).toUpperCase() + option.slice(1)}
              </button>
            ))}
          </div>
          <DataTable
            isEmpty={visibleLoans.length === 0}
            emptyMessage={`No ${view === "all" ? "" : `${view} `}loans found.`}
          >
            <thead>
              <tr>
                <th scope="col">Equipment</th>
                <th scope="col">Asset Tag</th>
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
                <th scope="col">Status</th>
                <th scope="col" className="cell-actions">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody>
              {visibleLoans.map((loan) => (
                <tr key={loan.id}>
                  <td>{loan.equipment_name}</td>
                  <td>{loan.asset_tag}</td>
                  <td>
                    {loan.borrower_name}
                    <br />
                    <a href={`mailto:${loan.borrower_email}`}>
                      {loan.borrower_email}
                    </a>
                  </td>
                  <td className="cell-date">
                    {formatDate(loan.checkout_date)}
                  </td>
                  <td className="cell-date">{formatDate(loan.due_date)}</td>
                  <td className="cell-date">
                    {formatDate(loan.return_date, "—")}
                  </td>
                  <td>
                    <StatusBadge status={loan.status} />
                  </td>
                  <td className="cell-actions">
                    {loan.status !== "returned" && (
                      <button
                        type="button"
                        className="btn btn-secondary"
                        disabled={submitting}
                        onClick={() => {
                          setSelectedLoan(loan);
                          setCondition("");
                          setConditionNotes("");
                          setError("");
                          setSuccess("");
                        }}
                      >
                        Check In
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </DataTable>
          {selectedLoan && (
            <section
              className="dashboard-section"
              aria-labelledby="check-in-title"
            >
              <h2 id="check-in-title">Confirm Equipment Check-In</h2>
              <p>
                {selectedLoan.equipment_name} ({selectedLoan.asset_tag}) —{" "}
                {selectedLoan.borrower_name}
              </p>
              <form className="data-form" onSubmit={handleCheckIn}>
                <FormField
                  label="Return condition"
                  id="return-condition"
                  required
                >
                  <select
                    className="form-control"
                    id="return-condition"
                    value={condition}
                    onChange={(event) => setCondition(event.target.value)}
                    required
                    disabled={submitting}
                  >
                    <option value="">Select return condition</option>
                    <option value="working">Working</option>
                    <option value="damaged">Damaged</option>
                    <option value="missing_parts">Missing Parts</option>
                  </select>
                </FormField>
                <FormField
                  label="Condition notes (optional)"
                  id="condition-notes"
                >
                  <textarea
                    className="form-control"
                    id="condition-notes"
                    value={conditionNotes}
                    onChange={(event) => setConditionNotes(event.target.value)}
                    disabled={submitting}
                  />
                </FormField>
                <div className="form-actions">
                  <button className="btn btn-primary" disabled={submitting}>
                    {submitting ? "Processing..." : "Confirm Check-In"}
                  </button>
                  <button
                    type="button"
                    className="btn btn-secondary"
                    disabled={submitting}
                    onClick={() => setSelectedLoan(null)}
                  >
                    Cancel
                  </button>
                </div>
              </form>
            </section>
          )}
        </>
      )}
    </main>
  );
}
