import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useLayoutEffect,
  useRef,
  useState,
} from "react";

import { getSession } from "../authService.mjs";
import { registerSessionFailureHandler } from "../api.js";
import { getAuthErrorMessage } from "../authErrors.mjs";

const UserContext = createContext(null);

export const UserProvider = ({ children }) => {
  const [user, setCurrentUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [authMessage, setAuthMessage] = useState("");

  const authVersion = useRef(0);

  /**
   * Replace authentication state and invalidate outstanding
   * session checks belonging to the previous identity.
   */
  const setUser = useCallback((nextUser) => {
    authVersion.current += 1;
    setCurrentUser(nextUser);
    setAuthMessage("");
  }, []);

  /**
   * Restore authentication through the configured backend
   * when the application initially loads.
   */
  useEffect(() => {
    let active = true;
    const version = authVersion.current;

    async function restoreSession() {
      try {
        const data = await getSession();

        if (active && version === authVersion.current) {
          setCurrentUser(data.loggedIn ? data.user : null);
        }
      } catch (error) {
        if (active && version === authVersion.current) {
          setCurrentUser(null);
          setAuthMessage(getAuthErrorMessage(error.status));
        }
      } finally {
        if (active) {
          setLoading(false);
        }
      }
    }

    restoreSession();

    return () => {
      active = false;
    };
  }, []);

  /**
   * Verify authentication following protected resource failures.
   *
   * Register before child components initiate resource requests.
   * Consolidate concurrent failures into one session verification.
   */
  useLayoutEffect(() => {
    if (!user) {
      return;
    }

    let active = true;
    let checking = false;

    const version = authVersion.current;

    function isCurrentSession() {
      return active && version === authVersion.current;
    }

    function clearExpiredSession() {
      authVersion.current += 1;
      setCurrentUser(null);
      setAuthMessage(getAuthErrorMessage(401));
    }

    async function verifySession(status) {
      if (checking || !isCurrentSession()) {
        return;
      }

      checking = true;

      try {
        const data = await getSession();

        if (!isCurrentSession()) {
          return;
        }

        if (!data.loggedIn || data.user.id !== user.id) {
          clearExpiredSession();
          return;
        }

        // Apply current account details and role changes.
        if (
          data.user.role !== user.role ||
          data.user.name !== user.name ||
          data.user.email !== user.email
        ) {
          setUser(data.user);
        }

        if (status === 419) {
          setAuthMessage(getAuthErrorMessage(419));
        }
      } catch (error) {
        if (!isCurrentSession()) {
          return;
        }

        if (error.status === 401) {
          clearExpiredSession();
          return;
        }

        // Preserve authentication during temporary service failures.
        setAuthMessage(getAuthErrorMessage(error.status));
      } finally {
        checking = false;
      }
    }

    const unregister = registerSessionFailureHandler(verifySession);

    return () => {
      active = false;
      unregister();
    };
  }, [user, setUser]);

  return (
    <UserContext.Provider
      value={{
        user,
        setUser,
        loading,
        authMessage,
        setAuthMessage,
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
