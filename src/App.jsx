import { useEffect } from "react";
import {
  BrowserRouter,
  Routes,
  Route,
  Navigate,
  Outlet,
  matchPath,
  useLocation,
} from "react-router-dom";

import { useUser } from "./context/UserContext";

import Home from "./Home";
import MyLoans from "./MyLoans";
import AddUser from "./AddUser";
import ViewUsers from "./ViewUsers";
import Login from "./Login";
import Logout from "./Logout";
import Equipment from "./Equipment";
import UserHistory from "./UserHistory";
import ActiveUserLoans from "./ActiveUserLoans";
import About from "./About";
import Users from "./Users";
import Checkout from "./Checkout";
import Loans from "./Loans";
import Footer from "./Footer";
import Header from "./Header";
import LaravelHealthCheck from "./components/LaravelHealthCheck";
import { LoadingState } from "./components/Feedback";
import { Message } from "./components/Feedback";

import "./App.css";

const STAFF_ROLES = ["lab_staff", "department_lead"];
const BORROWER_ROLES = ["borrower"];

const pageTitles = [
  ["/", "Home"],
  ["/login", "Login"],
  ["/equipment", "Manage Equipment"],
  ["/users", "Manage Users"],
  ["/users/:userId", "User Details"],
  ["/equipment/:equipmentId", "Equipment Details"],
  ["/logout", "Logout"],
  ["/add-user", "Create User"],
  ["/view-users", "View Users"],
  ["/user-history", "User History"],
  ["/active-user-loans", "Active User Loans"],
  ["/view-loans", "Loans"],
  ["/checkout-equipment", "New Checkout"],
  ["/my-loans", "My Loans"],
  ["/about", "About"],
];

function PageTitle() {
  const { pathname } = useLocation();

  useEffect(() => {
    const title =
      pageTitles.find(([path]) => matchPath(path, pathname))?.[1] ??
      "Page Not Found";

    document.title = `${title} | Equipment Checkout`;
  }, [pathname]);

  return null;
}

/**
 * Protect authenticated routes through the shared user context.
 *
 * Optional role restrictions control frontend navigation.
 * Backend authorization remains authoritative.
 */
function ProtectedRoute({ allowedRoles }) {
  const { user, loading } = useUser();

  if (loading) {
    return <LoadingState>Checking session...</LoadingState>;
  }

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  if (allowedRoles && !allowedRoles.includes(user.role)) {
    return (
      <main className="page-container">
        <h1>Access denied</h1>
        <p>You do not have permission to access this page.</p>
      </main>
    );
  }

  return <Outlet />;
}

/**
 * Display authentication feedback across application routes.
 */
function AuthenticationFeedback() {
  const { authMessage, setAuthMessage } = useUser();

  if (!authMessage) {
    return null;
  }

  return (
    <div className="page-container">
      <Message type="error">
        <div className="authentication-feedback">
          <span>{authMessage}</span>

          <button
            type="button"
            onClick={() => setAuthMessage("")}
            aria-label="Dismiss authentication message"
          >
            Dismiss
          </button>
        </div>
      </Message>
    </div>
  );
}

export default function App() {
  return (
    <BrowserRouter>
      {/* Verify Laravel connectivity during local development. */}
      {import.meta.env.DEV && <LaravelHealthCheck />}

      <PageTitle />
      <Header />
      <AuthenticationFeedback />

      <Routes>
        {/* Public routes */}
        <Route path="/" element={<Home />} />
        <Route path="/login" element={<Login />} />
        <Route path="/about" element={<About />} />

        {/* All authenticated application users */}
        <Route element={<ProtectedRoute />}>
          <Route path="/logout" element={<Logout />} />
          <Route path="/equipment" element={<Equipment />} />
          <Route path="/equipment/:equipmentId" element={<Equipment />} />

          {/* Preserve existing equipment navigation compatibility. */}
          <Route
            path="/view-equipment"
            element={<Navigate to="/equipment" replace />}
          />
        </Route>

        {/* Lab Staff and Department Lead functionality */}
        <Route element={<ProtectedRoute allowedRoles={STAFF_ROLES} />}>
          <Route path="/users" element={<Users />} />
          <Route path="/users/:userId" element={<Users />} />
          <Route path="/add-user" element={<AddUser />} />
          <Route path="/view-users" element={<ViewUsers />} />
          <Route path="/user-history" element={<UserHistory />} />
          <Route path="/active-user-loans" element={<ActiveUserLoans />} />
          <Route path="/view-loans" element={<Loans />} />
          <Route path="/checkout-equipment" element={<Checkout />} />
        </Route>

        {/* Borrower-exclusive functionality */}
        <Route element={<ProtectedRoute allowedRoles={BORROWER_ROLES} />}>
          <Route path="/my-loans" element={<MyLoans />} />
        </Route>
      </Routes>

      <Footer />
    </BrowserRouter>
  );
}
