/**
 * Identify authentication failures that require application-wide
 * session handling.
 */
export function requiresSessionCheck(status, path) {
  // Authentication endpoints manage their own response state.
  if (["/login", "/logout", "/session", "/health"].includes(path)) {
    return false;
  }

  return status === 401 || status === 419;
}

/**
 * Provide consistent user-facing authentication error messages.
 */
export function getAuthErrorMessage(status, operation = "request") {
  switch (status) {
    case 400:
    case 422:
      return operation === "login"
        ? "Please enter a valid email address and password."
        : "Please check the information you entered.";

    case 401:
      return operation === "login"
        ? "Invalid email or password."
        : "Your session has expired. Please log in again.";

    case 403:
      return "You do not have permission to perform this action.";

    case 419:
      return "Your security token has expired. Please try again.";

    case 429:
      return "Too many attempts. Please wait before trying again.";

    case 500:
    case 502:
    case 503:
    case 504:
      return "The service is temporarily unavailable. Please try again later.";

    default:
      return "Unable to complete your request. Please try again.";
  }
}
