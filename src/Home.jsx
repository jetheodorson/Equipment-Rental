import React from "react";
import { useUser } from "./context/UserContext";
import Dashboard from "./Dashboard";
import { LoadingState } from "./components/Feedback";

const Home = () => {
  const { user, loading } = useUser();

  if (loading) {
    return <LoadingState>Checking session...</LoadingState>;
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
