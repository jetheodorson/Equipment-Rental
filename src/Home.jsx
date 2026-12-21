import React from "react";
import { useUser } from "./context/UserContext";
import Dashboard from "./Dashboard";
import { LoadingState } from "./components/Feedback";
import { usesLaravelAuth } from "./authProvider.mjs";

const Home = () => {
  const { user, loading } = useUser();

  if (loading) {
    return <LoadingState>Checking session...</LoadingState>;
  }

  // Provide an authenticated landing page while resource
  // management endpoints are being migrated to Laravel.
  if (usesLaravelAuth && user) {
    return (
      <main className="page-container">
        <h1>Equipment Rental</h1>
        <h2>Welcome, {user.name}</h2>
        <p>You are signed in successfully.</p>
        <p>
          Equipment and loan management features are temporarily unavailable
          during the backend migration.
        </p>
      </main>
    );
  }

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
