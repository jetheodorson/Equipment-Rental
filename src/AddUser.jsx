import { useState } from "react";

import { api } from "./api";
import { useUser } from "./context/UserContext";

const Users = () => {
  const { user } = useUser();
  const [formData, setFormData] = useState({
    name: "",
    email: "",
    password: "",
    role: "borrower",
  });

  const [message, setMessage] = useState("");

  const handleChange = (e) => {
    setFormData({
      ...formData,
      [e.target.name]: e.target.value,
    });
  };

  const handleSubmit = async (e) => {
    e.preventDefault();

    if (!formData.name.trim() || !formData.password.trim()) {
      setMessage("All fields are required");
      return;
    }
    if (new TextEncoder().encode(formData.password).length > 72) {
      setMessage("Password cannot exceed 72 bytes.");
      return;
    }

    try {
      await api("/users", {
        method: "POST",
        body: {
          ...formData,
          name: formData.name.trim(),
          email: formData.email.trim(),
        },
      });

      setMessage("User created successfully!");

      setFormData({
        name: "",
        email: "",
        password: "",
        role: "borrower",
      });
    } catch (error) {
      setMessage(error.message);
    }
  };

  return (
    <div>
      <h2>Create User</h2>

      <form onSubmit={handleSubmit}>
        <div>
          <label>Name:</label>
          <input
            type="text"
            name="name"
            maxLength={100}
            value={formData.name}
            onChange={handleChange}
            required
          />
        </div>

        <div>
          <label>Email:</label>
          <input
            type="email"
            name="email"
            maxLength={255}
            value={formData.email}
            onChange={handleChange}
            required
          />
        </div>

        <div>
          <label>Password:</label>
          <input
            type="password"
            name="password"
            value={formData.password}
            onChange={handleChange}
            required
          />
        </div>

        <div>
          <label>Role:</label>
          <select name="role" value={formData.role} onChange={handleChange}>
            <option value="borrower">Borrower</option>
            {user?.role === "department_lead" && (
              <>
                <option value="lab_staff">Lab Staff</option>
                <option value="department_lead">Department Lead</option>
              </>
            )}
          </select>
        </div>

        <button type="submit">Create User</button>
      </form>

      {message && <p>{message}</p>}
    </div>
  );
};

export default Users;
