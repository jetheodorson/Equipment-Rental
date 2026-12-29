import { useEffect, useState } from "react";
import { formatDate } from "./utils/dates.mjs";

/**
 * Displays active equipment loans for authorized staff.
 * Staff will use this page to select equipment for check-in.
 */

import { api } from "./api";

export default function CheckInEquipment() {
  const [loans, setLoans] = useState([]);
  // Track the loan selected by staff for equipment check-in.
  const [selectedLoan, setSelectedLoan] = useState(null);
  // Track the return condition required by the existing backend.
  const [condition, setCondition] = useState("");
  // Optional notes describing the equipment's condition at check-in.
  const [conditionNotes, setConditionNotes] = useState("");

  // Prevent duplicate submissions while processing a return.
  const [submitting, setSubmitting] = useState(false);

  // Display confirmation after a successful equipment return.
  const [success, setSuccess] = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    // Retrieve active loans when the component first loads.
    async function fetchActiveLoans() {
      try {
        const data = await api("/loans/active");

        setLoans(data);
      } catch (err) {
        setError(err.message);
      } finally {
        setLoading(false);
      }
    }

    fetchActiveLoans();
  }, []);

  /**
   * Complete the selected equipment loan through the existing
   * staff-protected return endpoint.
   */
  async function handleCheckIn() {
    if (!selectedLoan || !condition || submitting) {
      return;
    }

    setSubmitting(true);
    setError("");
    setSuccess("");

    try {
      // Use the loan's primary key, not the equipment ID.
      await api(`/loans/${selectedLoan.id}/return`, {
        method: "PATCH",
        body: { condition, conditionNotes },
      });
      window.dispatchEvent(new Event("loan-returned"));

      // Remove the completed loan from the active-loans table.
      setLoans((currentLoans) =>
        currentLoans.filter((loan) => loan.id !== selectedLoan.id),
      );

      // Reset the form after a successful return.
      setSelectedLoan(null);

      // Clear the optional notes after a successful check-in.
      setConditionNotes("");
      setCondition("");

      setSuccess("Equipment checked in successfully!");
    } catch (err) {
      setError(err.message);
    } finally {
      setSubmitting(false);
    }
  }

  if (loading) {
    return <p>Loading active equipment loans...</p>;
  }

  return (
    <main>
      <h1>Equipment Check-In</h1>

      <p>Select an active equipment loan to process its return.</p>

      {/* Provide feedback after a check-in attempt. */}
      {success && <p role="status">{success}</p>}
      {error && <p role="alert">{error}</p>}

      {loans.length === 0 ? (
        <p>There are currently no active equipment loans.</p>
      ) : (
        <table>
          <thead>
            <tr>
              <th>Loan ID</th>
              <th>Equipment</th>
              <th>Asset Tag</th>
              <th>Borrower</th>
              <th>Due Date</th>
              <th>Action</th>
            </tr>
          </thead>

          <tbody>
            {loans.map((loan) => (
              <tr key={loan.id}>
                <td>{loan.id}</td>
                <td>{loan.equipment_name}</td>
                <td>{loan.asset_tag}</td>
                <td>{loan.borrower_name}</td>
                <td>{formatDate(loan.due_date)}</td>
                <td>
                  <button
                    type="button"
                    onClick={() => {
                      // Reset the condition and messages when selecting a loan.
                      setSelectedLoan(loan);
                      setCondition("");
                      setError("");
                      setSuccess("");
                    }}
                  >
                    Check In
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {/* Show the selected equipment before completing its return. */}
      {selectedLoan && (
        <section>
          <h2>Confirm Equipment Check-In</h2>

          <p>Equipment: {selectedLoan.equipment_name}</p>
          <p>Asset Tag: {selectedLoan.asset_tag}</p>
          <p>Borrower: {selectedLoan.borrower_name}</p>

          {/* The current backend requires a condition to process a return. */}
          <div>
            <label htmlFor="return-condition">Return Condition: </label>

            <select
              id="return-condition"
              value={condition}
              onChange={(e) => setCondition(e.target.value)}
              disabled={submitting}
            >
              <option value="">Select return condition</option>
              <option value="working">Working</option>
              <option value="damaged">Damaged</option>
              <option value="missing_parts">Missing Parts</option>
            </select>

            <div>
              <label htmlFor="condition-notes">
                Condition Notes (Optional)
              </label>
              <textarea
                id="condition-notes"
                value={conditionNotes}
                onChange={(e) => setConditionNotes(e.target.value)}
                placeholder="Describe any damage, missing parts, or other issues..."
                rows={3}
              />
            </div>
          </div>

          <button
            type="button"
            onClick={handleCheckIn}
            disabled={!condition || submitting}
          >
            {submitting ? "Processing..." : "Confirm Check-In"}
          </button>

          <button type="button" onClick={() => setSelectedLoan(null)}>
            Cancel
          </button>
        </section>
      )}
    </main>
  );
}
