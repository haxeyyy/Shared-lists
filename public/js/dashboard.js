const BASE_PATH = window.location.pathname.includes("/shared-lists/")
  ? "/shared-lists"
  : "";

const LISTS_API_URL = `${BASE_PATH}/api/lists.php`;
const ITEMS_API_URL = `${BASE_PATH}/api/items.php`;
const AUTH_API_URL = `${BASE_PATH}/api/auth.php`;

const avatar = document.getElementById("user-avatar");
const listGrid = document.getElementById("list-grid");
const logoutLink = document.getElementById("logout-link");

const userName = sessionStorage.getItem("userName")?.trim() || "";

if (avatar) {
  avatar.textContent = userName ? [...userName][0].toLocaleUpperCase() : "?";
}

async function requestJson(url, options = {}) {
  const response = await fetch(url, {
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      ...(options.body ? { "Content-Type": "application/json" } : {}),
    },
    ...options,
  });

  const data = await response.json().catch(() => ({}));

  if (!response.ok) {
    throw new Error(data.error || `Request failed (${response.status})`);
  }

  return data;
}

logoutLink?.addEventListener("click", async (event) => {
  event.preventDefault();

  try {
    await requestJson(`${AUTH_API_URL}?action=logout`, {
      method: "POST",
    });

    sessionStorage.removeItem("userName");
    window.location.assign(`${BASE_PATH}/public/index.html`);
  } catch (error) {
    window.alert(error.message || "Could not log out. Please try again.");
  }
});

function getCategoryClass(list) {
  switch (Number(list.category_id)) {
    case 1:
      return "shopping";
    case 2:
      return "groceries";
    case 3:
      return "chores";
    case 4:
      return "travel";
    case 5:
      return "study";
    case 6:
      return "work";
    case 7:
      return "events";
    case 8:
      return "gift-ideas";
    case 9:
      return "personal";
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
      return "Chores";
    case 4:
      return "Travel";
    case 5:
      return "Study";
    case 6:
      return "Work";
    case 7:
      return "Events";
    case 8:
      return "Gift ideas";
    case 9:
      return "Personal";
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

function addIconButton(parent, symbol, label, className, handler) {
  const button = document.createElement("button");

  button.type = "button";
  button.className = className;
  button.textContent = symbol;
  button.setAttribute("aria-label", label);
  button.title = label;
  button.addEventListener("click", handler);

  parent.appendChild(button);

  return button;
}

function itemPayload(item, overrides = {}) {
  return {
    name: overrides.name ?? item.name ?? "",
    quantity: Number(item.quantity ?? 1),
    unit: item.unit || "x",
    description: item.description ?? null,
    priority: item.priority || "Medium",
    status: overrides.status ?? item.status ?? "Pending",
  };
}

async function saveItem(item, overrides) {
  await requestJson(`${ITEMS_API_URL}?id=${encodeURIComponent(item.id)}`, {
    method: "PATCH",
    body: JSON.stringify(itemPayload(item, overrides)),
  });

  Object.assign(item, overrides);
}

function updateFooter(items, footer) {
  const completed = items.filter(
    (item) => item.status === "Completed",
  ).length;

  footer.textContent = `${completed} of ${items.length} items completed`;
}

function makeItemRow(item, items, footer) {
  const row = document.createElement("div");
  row.className = item.status === "Completed" ? "item done" : "item";

  const checkbox = document.createElement("input");
  checkbox.type = "checkbox";
  checkbox.checked = item.status === "Completed";
  checkbox.setAttribute(
    "aria-label",
    `Mark ${item.name || "item"} as completed`,
  );

  const name = addTextElement(
    row,
    "span",
    "item-name",
    item.name || "Unnamed item",
  );

  name.title = "Click to edit";
  name.tabIndex = 0;

  const quantityElement = addTextElement(
  row,
  "span",
  "item-quantity",
  `${Number(item.quantity ?? 1)} ${item.unit || "x"}`,
);


  async function editName() {
    if (row.querySelector(".item-edit-input")) return;

    const input = document.createElement("input");
    input.type = "text";
    input.maxLength = 200;
    input.className = "item-edit-input";
    input.value = item.name || "";
    input.setAttribute("aria-label", "Edit item name");

    name.replaceWith(input);
    input.focus();
    input.select();

    let finished = false;

    async function finish(save) {
      if (finished) return;
      finished = true;

      const newName = input.value.trim();

      if (save && newName && newName !== item.name) {
        try {
          await saveItem(item, { name: newName });
          name.textContent = newName;
        } catch (error) {
          window.alert(error.message || "Could not update the item.");
        }
      }

      input.replaceWith(name);
    }

    input.addEventListener("keydown", (event) => {
      if (event.key === "Enter") {
        event.preventDefault();
        finish(true);
      } else if (event.key === "Escape") {
        finish(false);
      }
    });

    input.addEventListener("blur", () => finish(true));
  }

  name.addEventListener("click", editName);

  name.addEventListener("keydown", (event) => {
    if (event.key === "Enter" || event.key === " ") {
      event.preventDefault();
      editName();
    }
  });

  checkbox.addEventListener("change", async () => {
  const unit = item.unit || "x";

  // Unchecking a completed line changes it back to Pending.
  if (item.status === "Completed" && !checkbox.checked) {
    checkbox.disabled = true;

    try {
      await saveItem(item, { status: "Pending" });
      row.classList.remove("done");
      updateFooter(items, footer);
    } catch (error) {
      checkbox.checked = true;
      window.alert(error.message || "Could not update item status.");
    } finally {
      checkbox.disabled = false;
    }

    return;
  }

  // Only pending items ask how much to check off.
  if (!checkbox.checked) return;

  const currentQuantity = Number(item.quantity ?? 1);
  const entered = window.prompt(
    `How many ${unit} of "${item.name}" are you checking off?`,
    String(currentQuantity),
  );

  if (entered === null) {
    checkbox.checked = false;
    return;
  }

  const checkedQuantity = Number(entered);

  if (
    !Number.isFinite(checkedQuantity) ||
    checkedQuantity <= 0 ||
    checkedQuantity > currentQuantity
  ) {
    checkbox.checked = false;
    window.alert(
      `Enter a quantity greater than 0 and no more than ${currentQuantity}.`,
    );
    return;
  }

  checkbox.disabled = true;

  try {
    // Keep a reference before the row might be removed.
    const itemsContainer = row.parentElement;

    // Add the amount to the Completed item.
    await requestJson(ITEMS_API_URL, {
      method: "POST",
      body: JSON.stringify({
        list_id: Number(item.list_id),
        name: item.name,
        quantity: checkedQuantity,
        unit,
        status: "Completed",
      }),
    });

    // Remove the checked amount from the Pending item.
    const result = await requestJson(
      `${ITEMS_API_URL}?id=${encodeURIComponent(item.id)}&quantity=${encodeURIComponent(checkedQuantity)}`,
      { method: "DELETE" },
    );

    if (result.deleted) {
      const index = items.indexOf(item);
      if (index !== -1) items.splice(index, 1);
      row.remove();
    } else {
      item.quantity = Number(result.remaining_quantity);
      quantityElement.textContent = `${item.quantity} ${unit}`;
      checkbox.checked = false;
    }

    // Reload and rebuild the visible items.
    const itemData = await requestJson(
      `${ITEMS_API_URL}?list_id=${encodeURIComponent(item.list_id)}`,
    );
    const updatedItems = Array.isArray(itemData.items) ? itemData.items : [];

    items.splice(0, items.length, ...updatedItems);

    if (itemsContainer) {
      itemsContainer.replaceChildren();

      for (const updatedItem of items) {
        itemsContainer.appendChild(makeItemRow(updatedItem, items, footer));
      }
    }

    updateFooter(items, footer);
  } catch (error) {
    checkbox.checked = false;
    window.alert(error.message || "Could not check off that quantity.");
  } finally {
    checkbox.disabled = false;
  }
});

  addIconButton(
    row,
    "🗑",
    `Delete ${item.name || "item"}`,
    "icon-button trash-button",
    async () => {
      if (!window.confirm(`Delete "${item.name}"?`)) return;

      try {
        await requestJson(
          `${ITEMS_API_URL}?id=${encodeURIComponent(item.id)}`,
          { method: "DELETE" },
        );

        const index = items.indexOf(item);
        if (index !== -1) {
          items.splice(index, 1);
        }

        row.remove();
        updateFooter(items, footer);
      } catch (error) {
        window.alert(error.message || "Could not delete the item.");
      }
    },
  );

  row.prepend(checkbox);

  return row;
}

async function addItemToList(list, items, itemsContainer, footer) {
  if (itemsContainer.querySelector(".new-item-row")) return;

  const row = document.createElement("div");
  row.className = "item new-item-row";

  const input = document.createElement("input");
  input.type = "text";
  input.maxLength = 200;
  input.placeholder = "Write an item";
  input.setAttribute("aria-label", "New item name");

  const quantityInput = document.createElement("input");
  quantityInput.type = "number";
  quantityInput.min = "0.01";
  quantityInput.step = "any";
  quantityInput.value = "1";
  quantityInput.className = "item-quantity-input";
  quantityInput.setAttribute("aria-label", "Item quantity");

  row.append(input, quantityInput);
  itemsContainer.appendChild(row);
  input.focus();

  let finished = false;

  function cancel() {
    if (finished) return;
    finished = true;
    row.remove();
  }

  async function save() {
    if (finished) return;

    const name = input.value.trim();
    if (!name) {
      cancel();
      return;
    }

    const quantity = Number(quantityInput.value);
    if (!Number.isFinite(quantity) || quantity <= 0) {
      window.alert("Enter a quantity greater than 0.");
      quantityInput.focus();
      return;
    }

    finished = true;
    input.disabled = true;
    quantityInput.disabled = true;

    try {
      await requestJson(ITEMS_API_URL, {
        method: "POST",
        body: JSON.stringify({
          list_id: Number(list.id),
          name,
          quantity,
          unit: "x",
        }),
      });

      const itemData = await requestJson(
        `${ITEMS_API_URL}?list_id=${encodeURIComponent(list.id)}`,
      );

      const updatedItems = Array.isArray(itemData.items)
        ? itemData.items
        : [];

      items.splice(0, items.length, ...updatedItems);
      itemsContainer.replaceChildren();

      for (const item of items) {
        itemsContainer.appendChild(makeItemRow(item, items, footer));
      }

      updateFooter(items, footer);
    } catch (error) {
      row.remove();
      window.alert(error.message || "Could not add the item.");
    }
  }

  input.addEventListener("keydown", (event) => {
    if (event.key === "Enter") {
      event.preventDefault();
      save();
    } else if (event.key === "Escape") {
      event.preventDefault();
      cancel();
    }
  });

  quantityInput.addEventListener("keydown", (event) => {
    if (event.key === "Enter") {
      event.preventDefault();
      save();
    } else if (event.key === "Escape") {
      event.preventDefault();
      cancel();
    }
  });
}


function renderList(list) {
  const card = document.createElement("article");
  card.className = `list-card ${getCategoryClass(list)}`.trim();

  const heading = document.createElement("div");
  heading.className = "list-heading";

  addTextElement(heading, "span", "category", getCategoryName(list));

  const titleRow = document.createElement("div");
  titleRow.className = "list-title-row";

  addTextElement(titleRow, "h2", "", list.name || "Untitled list");

  addIconButton(
    titleRow,
    "🗑",
    `Delete list ${list.name || ""}`,
    "icon-button trash-button list-trash-button",
    async () => {
      if (
        !window.confirm(
          `Delete "${list.name}" and its items? This cannot be undone.`,
        )
      ) {
        return;
      }

      try {
        await requestJson(
          `${LISTS_API_URL}?id=${encodeURIComponent(list.id)}`,
          { method: "DELETE" },
        );

        card.remove();

        if (!listGrid.querySelector(".list-card")) {
          addTextElement(listGrid, "p", "", "You don't have any lists yet.");
        }
      } catch (error) {
        window.alert(error.message || "Could not delete the list.");
      }
    },
  );

  heading.appendChild(titleRow);

  if (list.description) {
    addTextElement(heading, "p", "", list.description);
  }

  card.appendChild(heading);

  const itemsContainer = document.createElement("div");
  itemsContainer.className = "items";

  const items = Array.isArray(list.items) ? list.items : [];
  const footer = addTextElement(card, "div", "list-footer", "");

  for (const item of items) {
    itemsContainer.appendChild(makeItemRow(item, items, footer));
  }

  card.appendChild(itemsContainer);
  updateFooter(items, footer);

  addIconButton(
    card,
    "+",
    `Add item to ${list.name || "list"}`,
    "icon-button add-item-button",
    () => addItemToList(list, items, itemsContainer, footer),
  );

  listGrid.appendChild(card);
}

async function loadLists() {
  if (!listGrid) return;

  try {
    const data = await requestJson(LISTS_API_URL);
    const lists = Array.isArray(data.lists) ? data.lists : [];

    listGrid.replaceChildren();

    if (lists.length === 0) {
      addTextElement(listGrid, "p", "", "You don't have any lists yet.");
      return;
    }

    for (const list of lists) {
      try {
        const itemData = await requestJson(
          `${ITEMS_API_URL}?list_id=${encodeURIComponent(list.id)}`,
        );

        list.items = Array.isArray(itemData.items) ? itemData.items : [];
      } catch (error) {
        console.error(`Could not load items for list ${list.id}:`, error);
        list.items = [];
      }

      renderList(list);
    }
  } catch (error) {
    listGrid.replaceChildren();

    addTextElement(
      listGrid,
      "p",
      "",
      "Could not load your lists. Please try again.",
    );

    console.error("Could not load lists:", error);
  }
}

loadLists();
