const avatar = document.getElementById("user-avatar");
const name = sessionStorage.getItem("userName")?.trim() || "";

if (avatar) {
  avatar.textContent = name ? [...name][0].toLocaleUpperCase() : "?";
}

document.getElementById("logout-link")?.addEventListener("click", () => {
  sessionStorage.removeItem("userName");
});
