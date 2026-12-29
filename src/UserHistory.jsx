import { formatDate } from "./utils/dates.mjs";
import { findEquipment } from "./utils/loanDisplay.mjs";
import { useStaffBorrowerLoans } from "./hooks/useStaffBorrowerLoans";

const UserHistory = () => {
  const {
    borrowerId,
    handleChange,
    handleSubmit,
    submitted,
    message,
    sortedLoans,
    equipment,
  } = useStaffBorrowerLoans({ history: true });

  return (
    <div>
      <h2>User History</h2>

      <form onSubmit={handleSubmit}>
        <div>
          <label htmlFor="borrower-id">User ID</label> -
          <input
            id="borrower-id"
            type="number"
            name="borrower_id"
            value={borrowerId}
            onChange={handleChange}
          />
        </div>
        <button type="submit">Check</button>
      </form>

      {submitted && (
        <div>
          {message ? (
            <p>{message}</p>
          ) : (
            <table
              border="1"
              cellPadding="10"
              style={{
                width: "100%",
                borderCollapse: "collapse",
                marginBottom: "30px",
              }}
            >
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Equipment ID</th>
                  <th>Name</th>
                  <th>Asset Tag</th>
                  <th>Checkout Date</th>
                  <th>Due Date</th>
                  <th>Return Date</th>
                  <th>Return Condition</th>
                </tr>
              </thead>
              <tbody>
                {sortedLoans.map((loan) => {
                  const item = findEquipment(equipment, loan.equipment_id);
                  return (
                    <tr key={loan.id}>
                      <td>{loan.id}</td>
                      <td>{loan.equipment_id}</td>
                      <td>{item?.name ?? "N/A"}</td>
                      <td>{item?.asset_tag ?? "N/A"}</td>
                      <td>{formatDate(loan.checkout_date)}</td>
                      <td>{formatDate(loan.due_date)}</td>
                      <td>{formatDate(loan.return_date)}</td>
                      <td>{loan.return_condition || "N/A"}</td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          )}
        </div>
      )}
    </div>
  );
};

export default UserHistory;
