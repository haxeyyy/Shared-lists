const avatar = document.getElementById("user-avatar");
const listGrid = document.getElementById("list-grid");
const logoutLink = document.getElementById("logout-link");
const API_URL = "../../api/lists.php";

const userName = sessionStorage.getItem("userName")?.trim() || "";

if (avatar) {
  avatar.textContent = userName ? [...userName][0].toLocaleUpperCase() : "?";
}

logoutLink?.addEventListener("click", () => {
  sessionStorage.removeItem("userName");
});

function getCategoryClass(list) {
  switch (Number(list.category_id)) {
    case 1:
      return "shopping";
    case 2:
      return "groceries torn";
    case 3:
      return "chores";
    case 5:
      return "study";
    default:
      return "";
  }
}

function getCategoryName(list) {
  switch (Number(list.category_id)) {
    case 1:
      return "Shopping";
    case 2:
      return "Groceries";
    case 3:
      return "Household Chores";
    case 5:
      return "Study";
    default:
      return list.category_name || "List";
  }
}

function addTextElement(parent, tag, className, text) {
  const element = document.createElement(tag);

  if (className) {
    element.className = className;
  }

  element.textContent = text;
  parent.appendChild(element);
  return element;
}

function renderLists(lists) {
  if (!listGrid) return;

  listGrid.replaceChildren();

  if (!Array.isArray(lists) || lists.length === 0) {
    addTextElement(listGrid, "p", "", "You don't have any lists yet.");
    return;
  }

  for (const list of lists) {
    const card = document.createElement("article");
    card.className = `list-card ${getCategoryClass(list)}`.trim();

    const heading = document.createElement("div");
    heading.className = "list-heading";

    addTextElement(heading, "span", "category", getCategoryName(list));
    addTextElement(heading, "h2", "", list.name || "Untitled list");

    if (list.description) {
      addTextElement(heading, "p", "", list.description);
    }

    card.appendChild(heading);

    const itemsContainer = document.createElement("div");
    itemsContainer.className = "items";

    const items = Array.isArray(list.items) ? list.items : [];

    for (const item of items) {
      const itemElement = document.createElement("label");
      const checkbox = document.createElement("input");
      const itemName = document.createElement("span");

      checkbox.type = "checkbox";
      checkbox.checked = item.status === "Completed";
      checkbox.setAttribute(
        "aria-label",
        `Mark ${item.name || "item"} as completed`
      );

      itemElement.className = checkbox.checked ? "item done" : "item";
      itemName.textContent = item.name || "Unnamed item";

      itemElement.append(checkbox, itemName);
      itemsContainer.appendChild(itemElement);

      checkbox.addEventListener("change", async () => {
        const oldStatus = item.status || "Pending";
        const newStatus = checkbox.checked ? "Completed" : "Pending";

        checkbox.disabled = true;

        try {
          const response = await fetch(API_URL, {
            method: "PATCH",
            credentials: "same-origin",
            headers: {
              "Content-Type": "application/json",
              Accept: "application/json"
            },
            body: JSON.stringify({
              item_id: Number(item.id),
              status: newStatus
            })
          });

          const data = await response.json().catch(() => ({}));

          if (!response.ok) {
            throw new Error(data.error || "Could not update item");
          }

          item.status = newStatus;
          itemElement.classList.toggle("done", checkbox.checked);

          const completedCount = items.filter(
            (listItem) => listItem.status === "Completed"
          ).length;

          const footer = card.querySelector(".list-footer");
          if (footer) {
            footer.textContent =
              `${completedCount} of ${items.length} items completed`;
          }
        } catch (error) {
          checkbox.checked = oldStatus === "Completed";
          itemElement.classList.toggle("done", checkbox.checked);
          console.error("Could not update item status:", error);
        } finally {
          checkbox.disabled = false;
        }
      });
    }

    card.appendChild(itemsContainer);

    const completedCount = items.filter(
      (item) => item.status === "Completed"
    ).length;

    addTextElement(
      card,
      "div",
      "list-footer",
      `${completedCount} of ${items.length} items completed`
    );

    listGrid.appendChild(card);
  }
}

async function loadLists() {
  if (!listGrid) return;

  try {
    const response = await fetch(API_URL, {
      method: "GET",
      credentials: "same-origin",
      headers: { Accept: "application/json" }
    });

    const data = await response.json();

    if (!response.ok) {
      throw new Error(data.error || `Request failed (${response.status})`);
    }

    renderLists(data.lists);
  } catch (error) {
    listGrid.replaceChildren();
    addTextElement(
      listGrid,
      "p",
      "",
      "Could not load your lists. Please try again."
    );
    console.error("Could not load lists:", error);
  }
}

loadLists();
