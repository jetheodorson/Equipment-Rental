import { formatDate } from "./utils/dates.mjs";
import { useBorrowerLoans } from "./hooks/useBorrowerLoans";
import PageHeader from "./components/PageHeader";
import DataTable from "./components/DataTable";
import StatusBadge from "./components/StatusBadge";
import { Message, LoadingState } from "./components/Feedback";

export default function MyLoans() {
  const { loans, message, error } = useBorrowerLoans();

  return (
    <div className="page-container">
      <PageHeader
        title="My Loans"
        description="View your currently borrowed equipment and due dates."
      />

      {/* Display API errors and loading states. */}
      {error ? (
        <Message type="error">{error}</Message>
      ) : !loans ? (
        <LoadingState>Loading your loans...</LoadingState>
      ) : (
        <DataTable
          isEmpty={loans.length === 0}
          emptyMessage={message || "You currently have no active loans."}
        >
          <thead>
            <tr>
              <th scope="col">Equipment</th>
              <th scope="col" className="cell-date">
                Checkout Date
              </th>
              <th scope="col" className="cell-date">
                Due Date
              </th>
              <th scope="col">Status</th>
            </tr>
          </thead>

          <tbody>
            {loans.map((loan, i) => (
              <tr key={i}>
                <td>{loan.item_name}</td>
                <td className="cell-date">{formatDate(loan.checkout_date)}</td>
                <td className="cell-date">{formatDate(loan.due_date)}</td>
                <td>
                  <StatusBadge status={loan.status} />
                </td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
    </div>
  );
}
