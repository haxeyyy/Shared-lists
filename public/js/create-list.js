const BASE_PATH = window.location.pathname.includes("/shared-lists/")
  ? "/shared-lists"
  : "";

const API_URL = `${BASE_PATH}/api/lists.php`;
const ITEMS_API_URL = `${BASE_PATH}/api/items.php`;
const DASHBOARD_URL = "dashboard.html";

const form = document.getElementById("create-list-form");
const itemInputs = document.getElementById("item-inputs");
const addItemButton = document.getElementById("add-item-button");
const statusMessage = document.getElementById("form-status");
const submitButton = document.getElementById("submit-button");

const paperPreview = document.getElementById("paper-preview");

document.querySelectorAll('input[name="category_id"]').forEach((radio) => {
  radio.addEventListener("change", () => {
    if (!paperPreview) return;

    paperPreview.classList.remove(
      "paper-groceries",
      "paper-chores",
      "paper-study",
    );

    const styleByCategory = {
      2: "paper-groceries",
      3: "paper-chores",
      5: "paper-study",
    };

    paperPreview.classList.add(
      styleByCategory[radio.value] || "paper-groceries",
    );
  });
});

function updateItemRows() {
  if (!itemInputs) return;

  const rows = [...itemInputs.querySelectorAll(".item-input-row")];

  rows.forEach((row, index) => {
    const input = row.querySelector('input[name="items[]"]');
    const label = row.querySelector("label");
    const removeButton = row.querySelector(".remove-item-button");
    const itemNumber = index + 1;

    if (input) {
      input.id = `item-${itemNumber}`;
    }

    if (label && input) {
      label.htmlFor = input.id;
      label.textContent = `Item ${itemNumber}`;
    }

    if (removeButton) {
      removeButton.setAttribute("aria-label", `Remove item ${itemNumber}`);
    }
  });
}

function addItemRow() {
  if (!itemInputs) return;

  const row = document.createElement("div");
  row.className = "item-input-row";

  const label = document.createElement("label");
  label.className = "visually-hidden";

  const input = document.createElement("input");
  input.type = "text";
  input.name = "items[]";
  input.maxLength = 200;
  input.placeholder = "Enter a list item";

  const removeButton = document.createElement("button");
  removeButton.type = "button";
  removeButton.className = "remove-item-button";
  removeButton.textContent = "Remove";

  row.append(label, input, removeButton);
  itemInputs.appendChild(row);

  updateItemRows();
  input.focus();
}

async function postJson(url, body) {
  const response = await fetch(url, {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
    },
    body: JSON.stringify(body),
  });

  const data = await response.json().catch(() => ({}));

  if (!response.ok) {
    throw new Error(data.error || `Request failed (${response.status})`);
  }

  return data;
}

addItemButton?.addEventListener("click", addItemRow);

itemInputs?.addEventListener("click", (event) => {
  const removeButton = event.target.closest(".remove-item-button");
  if (!removeButton) return;

  const rows = itemInputs.querySelectorAll(".item-input-row");
  const row = removeButton.closest(".item-input-row");

  if (rows.length === 1) {
    const input = rows[0].querySelector('input[name="items[]"]');
    if (input) {
      input.value = "";
      input.focus();
    }
    return;
  }

  row?.remove();
  updateItemRows();
});

form?.addEventListener("submit", async (event) => {
  event.preventDefault();

  if (!statusMessage || !submitButton) return;

  statusMessage.textContent = "";
  submitButton.disabled = true;

  const formData = new FormData(form);
  const name = String(formData.get("name") || "").trim();
  const categoryId = Number(formData.get("category_id"));
  const description = String(formData.get("description") || "").trim() || null;

  const items = [...form.querySelectorAll('input[name="items[]"]')]
    .map((input) => input.value.trim())
    .filter(Boolean);

  try {
    if (!name) {
      throw new Error("Enter a list name.");
    }

    if (!Number.isInteger(categoryId) || categoryId <= 0) {
      throw new Error("Choose a category.");
    }

    // Your HTML already contains the database category IDs: 2, 3, and 5.
    const listData = await postJson(API_URL, {
      name,
      category_id: categoryId,
      description,
    });

    const listId = Number(listData.id);

    if (!Number.isInteger(listId) || listId <= 0) {
      throw new Error(
        "The list was created, but the server did not return its ID.",
      );
    }

    for (const itemName of items) {
      await postJson(ITEMS_API_URL, {
        list_id: listId,
        name: itemName,
      });
    }

    window.location.href = DASHBOARD_URL;
  } catch (error) {
    statusMessage.textContent =
      error.message || "Could not create the list. Please try again.";
    submitButton.disabled = false;
  }
});

updateItemRows();
