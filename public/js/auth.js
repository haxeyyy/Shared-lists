const form =
  document.getElementById("loginForm") ||
  document.getElementById("registrationForm");

if (form) {
  const isRegistration = form.id === "registrationForm";

  form.addEventListener("submit", async (event) => {
    event.preventDefault();

    const email = document.getElementById("email")?.value.trim() || "";
    const password = document.getElementById("password")?.value || "";
    const errorBox = document.getElementById("errorMessage");

    if (errorBox) errorBox.textContent = "";

    const data = isRegistration
      ? {
          name: document.getElementById("name")?.value.trim() || "",
          email,
          password
        }
      : { email, password };

    try {
      const action = isRegistration ? "register" : "login";

      const response = await fetch(`../api/auth.php?action=${action}`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(data)
      });

      const result = await response.json();

      if (!response.ok) {
        if (errorBox) {
          errorBox.textContent = result.error || "Request failed";
        }
        return;
      }

      if (isRegistration) {
        window.location.href = "login.html";
        return;
      }

      // The login API response includes result.user.name.
      if (result.user?.name) {
        sessionStorage.setItem("userName", result.user.name);
      }

      window.location.href = "dashboard.html";
    } catch {
      if (errorBox) {
        errorBox.textContent = "Server connection error";
      }
    }
  });
}
