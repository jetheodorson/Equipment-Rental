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
import { usesLaravelAuth } from "./authProvider.mjs";

import Home from "./Home";
import MyLoans from "./MyLoans";
import AddUser from "./AddUser";
import ViewUsers from "./ViewUsers";

import ViewEquipment from "./ViewEquipment";
import Login from "./Login";
import Logout from "./Logout";
import Equipment from "./Equipment";
import UserHistory from "./UserHistory";
import ActiveUserLoans from "./ActiveUserLoans";
import About from "./About";

import Users from "./Users";

// Sprint 3 equipment checkout, check-in, and overdue features.
import Checkout from "./Checkout";
import Loans from "./Loans";
import Footer from "./Footer";
import Header from "./Header";
import LaravelHealthCheck from "./components/LaravelHealthCheck";

import "./App.css";

const pageTitles = [
  ["/", "Home"],
  ["/login", "Login"],
  ["/equipment", "Manage Equipment"],
  ["/users", "Manage Users"],
  ["/users/:userId", "User Details"],
  ["/equipment/:equipmentId", "Equipment Details"],
  ["/logout", "Logout"],
  ["/add-user", "Create User"],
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
 * Keep unmigrated resource routes isolated from Laravel authentication.
 * Remove this restriction as resource endpoints migrate to Laravel.
 */
function ExpressResourceRoute() {
  if (usesLaravelAuth) {
    return <Navigate to="/" replace />;
  }

  return <Outlet />;
}

// Protect routes that require login.
function ProtectedRoute({ children }) {
  const { user, loading } = useUser();

  if (loading) {
    return <p>Checking session...</p>;
  }

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  return children;
}

// Restrict staff functionality to authorized roles.
function StaffRoute({ children }) {
  const { user, loading } = useUser();

  if (loading) {
    return <p>Checking session...</p>;
  }

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  if (!["lab_staff", "department_lead"].includes(user.role)) {
    return <p>Access denied.</p>;
  }

  return children;
}

// Restrict borrower loan information to borrower accounts.
function BorrowerRoute({ children }) {
  const { user, loading } = useUser();

  if (loading) {
    return <p>Checking session...</p>;
  }

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  if (user.role !== "borrower") {
    return <p>Access denied.</p>;
  }

  return children;
}

export default function App() {
  return (
    <BrowserRouter>
      {/* Verify Laravel connectivity only during local development. */}
      {import.meta.env.DEV && <LaravelHealthCheck />}

      <PageTitle />
      <Header />

      {/* Route Switchboard */}
      <Routes>
        {/* Public routes */}
        <Route path="/" element={<Home />} />

        <Route path="/login" element={<Login />} />

        <Route path="/about" element={<About />} />

        {/* Authentication routes available through either provider */}
        <Route
          path="/logout"
          element={
            <ProtectedRoute>
              <Logout />
            </ProtectedRoute>
          }
        />

        {/* Resources awaiting Laravel backend migration */}
        <Route element={<ExpressResourceRoute />}>
          {/* Authenticated user routes */}
          <Route
            path="/equipment"
            element={
              <ProtectedRoute>
                <Equipment />
              </ProtectedRoute>
            }
          />

          <Route
            path="/users"
            element={
              <ProtectedRoute>
                <Users />
              </ProtectedRoute>
            }
          />

          <Route
            path="/users/:userId"
            element={
              <ProtectedRoute>
                <Users />
              </ProtectedRoute>
            }
          />

          <Route path="/equipment/:equipmentId" element={<Equipment />} />

          {/* Staff-only routes */}
          <Route
            path="/add-user"
            element={
              <StaffRoute>
                <AddUser />
              </StaffRoute>
            }
          />

          <Route
            path="/view-users"
            element={
              <StaffRoute>
                <ViewUsers />
              </StaffRoute>
            }
          />

          <Route
            path="/user-history"
            element={
              <StaffRoute>
                <UserHistory />
              </StaffRoute>
            }
          />

          <Route
            path="/active-user-loans"
            element={
              <StaffRoute>
                <ActiveUserLoans />
              </StaffRoute>
            }
          />

          <Route
            path="/view-loans"
            element={
              <StaffRoute>
                <Loans />
              </StaffRoute>
            }
          />

          <Route
            path="/checkout-equipment"
            element={
              <StaffRoute>
                <Checkout />
              </StaffRoute>
            }
          />

          {/* Borrower-only routes */}
          <Route
            path="/my-loans"
            element={
              <BorrowerRoute>
                <MyLoans />
              </BorrowerRoute>
            }
          />
        </Route>
      </Routes>
      <Footer />
    </BrowserRouter>
  );
}
