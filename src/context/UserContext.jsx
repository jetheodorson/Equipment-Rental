import { createContext, useContext, useState, useEffect } from "react";
import { getSession } from "../authService.mjs";

const UserContext = createContext(null);

export const UserProvider = ({ children }) => {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let active = true;

    /**
     * Restore authentication through the configured backend.
     */
    const checkSession = async () => {
      try {
        const data = await getSession();

        if (active) {
          setUser(data.loggedIn ? data.user : null);
        }
      } catch (error) {
        if (active) {
          console.error("Unable to restore authentication:", error.message);
          setUser(null);
        }
      } finally {
        if (active) {
          setLoading(false);
        }
      }
    };

    checkSession();

    return () => {
      active = false;
    };
  }, []);

  return (
    <UserContext.Provider
      value={{
        user,
        setUser,
        loading,
      }}
    >
      {children}
    </UserContext.Provider>
  );
};

/**
 * Access the current authentication context.
 */
export const useUser = () => {
  return useContext(UserContext);
};
