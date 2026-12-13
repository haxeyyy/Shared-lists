const BASE_PATH = window.location.pathname.includes("/shared-lists/")
  ? "/shared-lists"
  : "";

const CATEGORIES_API_URL = `${BASE_PATH}/api/categories.php`;
const LISTS_API_URL = `${BASE_PATH}/api/lists.php`;
const ITEMS_API_URL = `${BASE_PATH}/api/items.php`;
const DASHBOARD_URL = `${BASE_PATH}/public/dashboard.html`;

const form = document.getElementById("create-list-form");
const categoryGrid = document.getElementById("category-grid");
const itemInputs = document.getElementById("item-inputs");
const addItemButton = document.getElementById("add-item-button");
const statusMessage = document.getElementById("form-status");
const submitButton = document.getElementById("submit-button");
const paperPreview = document.getElementById("paper-preview");

const paperClassByCategory = {
  2: "paper-groceries",
  3: "paper-chores",
  5: "paper-study",
};

const optionClassByCategory = {
  2: "groceries-option",
  3: "chores-option",
  5: "study-option",
};

const themeByCategoryName = {
  events: "events",
  "gift ideas": "gift-ideas",
  personal: "personal",
  shopping: "shopping",
  travel: "travel",
  work: "work",
};

const customPaperClasses = [
  "paper-events",
  "paper-gift-ideas",
  "paper-personal",
  "paper-shopping",
  "paper-travel",
  "paper-work",
];

function getCategoryTheme(name) {
  return themeByCategoryName[String(name || "").trim().toLowerCase()] || null;
}

function updatePaperPreview(categoryId, categoryName) {
  if (!paperPreview) return;

  const builtInPaperClass = paperClassByCategory[categoryId];

  if (builtInPaperClass) {
    paperPreview.classList.remove("paper-custom", ...customPaperClasses);
    paperPreview.classList.remove(
      "paper-groceries",
      "paper-chores",
      "paper-study",
    );
    paperPreview.classList.add(builtInPaperClass);
    return;
  }

  paperPreview.classList.remove(
    "paper-groceries",
    "paper-chores",
    "paper-study",
    ...customPaperClasses,
  );
  paperPreview.classList.add("paper-custom");

  const theme = getCategoryTheme(categoryName);
  if (theme) {
    paperPreview.classList.add(`paper-${theme}`);
  }
}

async function loadCategories() {
  if (!categoryGrid) return;

  const response = await fetch(CATEGORIES_API_URL, {
    credentials: "same-origin",
    headers: { Accept: "application/json" },
  });

  if (!response.ok) {
    throw new Error(`Could not load categories (${response.status}).`);
  }

  const data = await response.json();
  const categories = Array.isArray(data) ? data : data.categories;

  if (!Array.isArray(categories)) {
    throw new Error("The categories API returned an unexpected response.");
  }

  categoryGrid.replaceChildren();

  let firstCategory = null;

  categories.forEach((category) => {
    const id = Number(category.id);
    const name = String(category.name || "").trim();

    if (!Number.isInteger(id) || id <= 0 || !name) return;

    if (firstCategory === null) {
      firstCategory = { id, name };
    }

    const label = document.createElement("label");
    label.className = "category-option";

    const builtInOptionClass = optionClassByCategory[id];
    if (builtInOptionClass) {
      label.classList.add(builtInOptionClass);
    }

    const theme = getCategoryTheme(name);
    if (theme) {
      label.classList.add(`category-${theme}`);
    }

    const radio = document.createElement("input");
    radio.type = "radio";
    radio.name = "category_id";
    radio.value = String(id);
    radio.required = true;
    radio.checked = firstCategory.id === id;

    const card = document.createElement("span");
    card.className = "category-card";

    const categoryLabel = document.createElement("span");
    categoryLabel.className = "category-label";
    categoryLabel.textContent = name;

    const title = document.createElement("strong");
    title.textContent = name;

    const description = document.createElement("span");
    description.className = "category-description";
    description.textContent = "A page for your list.";

    card.append(categoryLabel, title, description);
    label.append(radio, card);
    categoryGrid.appendChild(label);

    radio.addEventListener("change", () => {
      updatePaperPreview(id, name);
    });
  });

  if (!firstCategory) {
    throw new Error("No categories are available.");
  }

  updatePaperPreview(firstCategory.id, firstCategory.name);
}

function addQuantityInput(row) {
  let quantityInput = row.querySelector('input[name="item_quantities[]"]');

  if (!quantityInput) {
    quantityInput = document.createElement("input");
    quantityInput.type = "number";
    quantityInput.name = "item_quantities[]";
    quantityInput.min = "1";
    quantityInput.step = "1";
    quantityInput.value = "1";
    quantityInput.className = "item-quantity-input";
    quantityInput.setAttribute("aria-label", "Item quantity");

    const nameInput = row.querySelector('input[name="items[]"]');

    if (nameInput) {
      nameInput.insertAdjacentElement("afterend", quantityInput);
    } else {
      row.appendChild(quantityInput);
    }
  }

  if (!quantityInput.value || Number(quantityInput.value) < 1) {
    quantityInput.value = "1";
  }

  return quantityInput;
}

function updateItemRows() {
  if (!itemInputs) return;

  const rows = [...itemInputs.querySelectorAll(".item-input-row")];

  rows.forEach((row, index) => {
    const input = row.querySelector('input[name="items[]"]');
    const label = row.querySelector("label");
    const removeButton = row.querySelector(".remove-item-button");
    const itemNumber = index + 1;

    // Remove the old decorative check, if the row came from the HTML.
    row.querySelector(".paper-checkbox")?.remove();

    if (input) {
      input.id = `item-${itemNumber}`;
    }

    if (label && input) {
      label.htmlFor = input.id;
      label.textContent = `Item ${itemNumber}`;
    }

    addQuantityInput(row);

    if (removeButton) {
      removeButton.textContent = "×";
      removeButton.setAttribute("aria-label", `Remove item ${itemNumber}`);
      removeButton.title = `Remove item ${itemNumber}`;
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
  input.placeholder = "Write an item";

  const quantityInput = document.createElement("input");
  quantityInput.type = "number";
  quantityInput.name = "item_quantities[]";
  quantityInput.min = "1";
  quantityInput.step = "1";
  quantityInput.value = "1";
  quantityInput.className = "item-quantity-input";
  quantityInput.setAttribute("aria-label", "Item quantity");

  const removeButton = document.createElement("button");
  removeButton.type = "button";
  removeButton.className = "remove-item-button";
  removeButton.setAttribute("aria-label", "Remove item");
  removeButton.title = "Remove item";
  removeButton.textContent = "×";

  row.append(label, input, quantityInput, removeButton);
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
    throw new Error(data.error || `Request failed (${response.status}).`);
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

    const quantityInput = rows[0].querySelector(
      'input[name="item_quantities[]"]',
    );

    if (quantityInput) {
      quantityInput.value = "1";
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
  const description =
    String(formData.get("description") || "").trim() || null;

  const itemRows = [...form.querySelectorAll(".item-input-row")]
    .map((row) => {
      const itemName = row.querySelector('input[name="items[]"]')?.value.trim() || "";
      const rawQuantity = Number(
        row.querySelector('input[name="item_quantities[]"]')?.value || 1,
      );

      return {
        name: itemName,
        quantity:
          Number.isFinite(rawQuantity) && rawQuantity >= 1
            ? rawQuantity
            : 1,
      };
    })
    .filter((item) => item.name);

  try {
    if (!name) {
      throw new Error("Enter a list name.");
    }

    if (!Number.isInteger(categoryId) || categoryId <= 0) {
      throw new Error("Choose a list style.");
    }

    const listData = await postJson(LISTS_API_URL, {
      name,
      category_id: categoryId,
      description,
    });

    const listId = Number(listData.id);

    if (!Number.isInteger(listId) || listId <= 0) {
      throw new Error("The server did not return the new list ID.");
    }

    for (const item of itemRows) {
      await postJson(ITEMS_API_URL, {
        list_id: listId,
        name: item.name,
        quantity: item.quantity,
        unit: "x",
      });
    }

    window.location.assign(DASHBOARD_URL);
  } catch (error) {
    statusMessage.textContent =
      error.message || "Could not create the list. Please try again.";
    submitButton.disabled = false;
  }
});

loadCategories().catch((error) => {
  if (statusMessage) {
    statusMessage.textContent =
      error.message || "Could not load categories.";
  }
});

updateItemRows();
