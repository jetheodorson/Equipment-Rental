import React, { useState } from "react";
import { useUser } from "./context/UserContext";
import { useNavigate } from "react-router-dom";

import { logout } from "./authService.mjs";

const Logout = () => {
  const [message, setMessage] = useState("");
  const [loading, setLoading] = useState(false);
  const { setUser } = useUser();

  const handleLogout = async () => {
    setLoading(true);
    setMessage("");

    try {
      await logout();

      setMessage("Logged out successfully!");
      setUser(null);

      // Redirect to login page
      navigate("/login");
    } catch (error) {
      setMessage(error.message);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div>
      <button onClick={handleLogout} disabled={loading}>
        {loading ? "Logging out..." : "Logout"}
      </button>

      {message && <p>{message}</p>}
    </div>
  );
};

export default Logout;
