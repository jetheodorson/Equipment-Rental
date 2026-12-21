import { useUser } from "./context/UserContext";
import { api } from "./api";
import { usesLaravelAuth } from "./authProvider.mjs";
import { logout } from "./authService.mjs";
import { NavLink, useLocation, useNavigate } from "react-router-dom";
import { useState, useEffect, Fragment } from "react";

export default function Header() {
  const { user, loading, setUser } = useUser();
  const { pathname: currentPath } = useLocation();
  const [matchCount, setMatchCount] = useState(0);
  const navigate = useNavigate();

  const handleLoanNotification = async () => {
    try {
      const loans = await api("/loans/overdue", {
        method: "GET",
      });
      setMatchCount(loans.length);
    } catch (error) {
      console.error(error);
    }
  };
  const handleLogout = async () => {
    try {
      await logout();
      setUser(null);

      // Redirect to login page
      navigate("/login");
    } catch (error) {
      console.error(error.message);
    }
  };

  function displayRole() {
    const role = user?.role || null;

    if (role === "department_lead") {
      return "Department Lead";
    }
    if (role === "lab_staff") {
      return "Lab Staff";
    }
    if (role === "borrower") {
      return "Borrower";
    }
    if (role === null) {
      return "No role";
    }
  }

  const roleOutput = displayRole();
  // Resource management remains available through Express
  // until the corresponding Laravel endpoints are migrated.
  const adminPaths = usesLaravelAuth
    ? [{ label: "Home", href: "/" }]
    : [
        { label: "Dashboard", href: "/" },
        { label: "Equipment", href: "/equipment" },
        { label: "Loans", href: "/view-loans" },
        { label: "Users", href: "/users" },
      ];

  const borrowerPaths = usesLaravelAuth
    ? [{ label: "Home", href: "/" }]
    : [
        { label: "Browse Equipment", href: "/equipment" },
        { label: "My Loans", href: "/my-loans" },
      ];

  const noRolePaths = [{ label: "Login", href: "/login" }];

  useEffect(() => {
    // Overdue loan notifications still depend on Express.
    if (usesLaravelAuth) {
      return;
    }

    if (user?.role === "lab_staff" || user?.role === "department_lead") {
      handleLoanNotification();
    }
  }, [user?.id, user?.role, currentPath]);
  return (
    <>
      {/* Admin/Lab Staff Header */}
      {!loading && ["lab_staff", "department_lead"].includes(user?.role) && (
        <header className="site-header">
          <div className="page-container site-header__inner">
            <NavLink className="brand" to="/">
              <svg
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
                aria-hidden="true"
              >
                <rect x="3" y="7" width="18" height="13" rx="2" />
                <path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
              </svg>
              Equipment Lab
            </NavLink>
            <nav className="nav" aria-label="Main">
              {adminPaths.map((path) => {
                const isActive = currentPath === path.href;
                return (
                  <>
                    <NavLink
                      key={path.href}
                      className="nav-item"
                      to={path.href}
                      aria-current={isActive ? "page" : undefined}
                    >
                      {path.label}

                      {path.label === "Loans" && matchCount > 0 && (
                        <span
                          className="nav__count"
                          aria-label={`${matchCount} overdue`}
                        >
                          {matchCount > 99 ? "99+" : matchCount}
                        </span>
                      )}
                    </NavLink>
                  </>
                );
              })}
            </nav>
            <div className="header-actions">
              <details className="user-menu">
                <summary>
                  <span className="avatar" aria-hidden="true">
                    {user?.name.slice(0, 2).toUpperCase()}
                  </span>
                  {user?.name}
                  <svg
                    width="14"
                    height="14"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2"
                    aria-hidden="true"
                  >
                    <path d="m6 9 6 6 6-6" />
                  </svg>
                </summary>
                <div className="menu" role="menu">
                  <div className="menu__header">
                    <strong>{user?.name}</strong>
                    <span className="muted">
                      {user?.email} &middot; {roleOutput}
                    </span>
                  </div>
                  <hr />
                  <form action={handleLogout}>
                    <button type="submit" role="menuitem">
                      Log out
                    </button>
                  </form>
                </div>
              </details>
            </div>
          </div>
        </header>
      )}

      {/* Borrower Header */}
      {!loading && ["borrower"].includes(user?.role) && (
        <header className="site-header">
          <div className="page-container site-header__inner">
            <NavLink className="brand" to="/">
              <svg
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
                aria-hidden="true"
              >
                <rect x="3" y="7" width="18" height="13" rx="2" />
                <path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
              </svg>
              Equipment Lab
            </NavLink>
            <nav className="nav" aria-label="Main">
              {borrowerPaths.map((path) => {
                const isActive = currentPath === path.href;
                return (
                  <Fragment key={path.href}>
                    <NavLink
                      className="nav-item"
                      key={path.href}
                      to={path.href}
                      aria-current={isActive ? "page" : undefined}
                    >
                      {path.label}
                    </NavLink>
                  </Fragment>
                );
              })}
            </nav>
            <div className="header-actions">
              <details className="user-menu">
                <summary>
                  <span className="avatar" aria-hidden="true">
                    {user?.name.slice(0, 2).toUpperCase()}
                  </span>
                  {user?.name}
                  <svg
                    width="14"
                    height="14"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2"
                    aria-hidden="true"
                  >
                    <path d="m6 9 6 6 6-6" />
                  </svg>
                </summary>
                <div className="menu" role="menu">
                  <div className="menu__header">
                    <strong>{user?.name}</strong>
                    <span className="muted">
                      {user?.email} &middot; {roleOutput}
                    </span>
                  </div>
                  <hr />
                  <form action={handleLogout}>
                    <button type="submit" role="menuitem">
                      Log out
                    </button>
                  </form>
                </div>
              </details>
            </div>
          </div>
        </header>
      )}

      {/* Not logged in Header */}
      {!loading && !user && (
        <header className="site-header">
          <div className="page-container site-header__inner">
            <NavLink className="brand" to="/">
              <svg
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
                aria-hidden="true"
              >
                <rect x="3" y="7" width="18" height="13" rx="2" />
                <path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
              </svg>
              Equipment Lab
            </NavLink>
            <nav className="nav" aria-label="Main">
              {noRolePaths.map((path) => {
                const isActive = currentPath === path.href;
                return (
                  <NavLink
                    className="nav-item"
                    key={path.href}
                    to={path.href}
                    aria-current={isActive ? "page" : undefined}
                  >
                    {path.label}
                  </NavLink>
                );
              })}
            </nav>
          </div>
        </header>
      )}
    </>
  );
}
