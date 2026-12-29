import { useUser } from "./context/UserContext";
import Dashboard from "./Dashboard";
import { Link } from "react-router-dom";
import { LoadingState, Message } from "./components/Feedback";
import PageHeader from "./components/PageHeader";
import { useBorrowerLoans } from "./hooks/useBorrowerLoans";

function BorrowerDashboard({ user }) {
  const { loans, error } = useBorrowerLoans();

  return (
    <main className="page-container">
      <PageHeader
        title="Welcome to Equipment Checkout"
        description={`Logged in as: ${user.name} (Borrower)`}
      >
        <Link className="btn btn-primary" to="/my-loans">
          View My Loans
        </Link>
      </PageHeader>
      {error ? (
        <Message type="error">{error}</Message>
      ) : !loans ? (
        <LoadingState>Loading your loans...</LoadingState>
      ) : (
        <section className="dashboard-stats" aria-label="My loan summary">
          <div className="dashboard-stat">
            <span>Outstanding loans</span>
            <strong>{loans.length}</strong>
          </div>
          <div className="dashboard-stat">
            <span>Overdue loans</span>
            <strong>
              {loans.filter((loan) => loan.status === "overdue").length}
            </strong>
          </div>
        </section>
      )}
    </main>
  );
}

const Home = () => {
  const { user, loading } = useUser();

  if (loading) {
    return <LoadingState>Checking session...</LoadingState>;
  }

  if (user?.role === "borrower") {
    return <BorrowerDashboard user={user} />;
  }

  // Display the operational dashboard for authorized staff.
  if (["lab_staff", "department_lead"].includes(user?.role)) {
    return <Dashboard user={user} />;
  }

  return (
    <div>
      <header>
        <h3>Welcome to Equipment Checkout</h3>
      </header>

      {user && (
        <>
          <p>Logged in as: {user.name}</p>
          <p>Your role: {user.role}</p>
        </>
      )}
    </div>
  );
};

export default Home;
