const API_URL = "../../api/lists.php";
const DASHBOARD_URL = "dashboard.html";

const form = document.getElementById("create-list-form");
const itemInputs = document.getElementById("item-inputs");
const addItemButton = document.getElementById("add-item-button");
const statusMessage = document.getElementById("form-status");
const submitButton = document.getElementById("submit-button");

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

  const items = [...form.querySelectorAll('input[name="items[]"]')]
    .map((input) => input.value.trim())
    .filter(Boolean);

  const htmlCategoryId = Number(formData.get("category_id"));

  // Maps the category values currently in your HTML to the database IDs.
  const categoryIdMap = {
    1: 2, // Groceries
    2: 3, // Household Chores
    3: 5  // Study
  };

  const payload = {
    name: String(formData.get("name") || "").trim(),
    category_id: categoryIdMap[htmlCategoryId],
    description: String(formData.get("description") || "").trim() || null,
    items
  };

  try {
    const response = await fetch(API_URL, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json"
      },
      body: JSON.stringify(payload)
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
      throw new Error(
        data.error || `Could not create list (${response.status})`
      );
    }

    window.location.href = DASHBOARD_URL;
  } catch (error) {
    statusMessage.textContent =
      error.message || "Could not create the list. Please try again.";
    submitButton.disabled = false;
  }
});

updateItemRows();
