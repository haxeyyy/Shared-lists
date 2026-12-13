# Shared Lists – Task & List Management System

Shared Lists is a multi-platform information system for creating, organizing, and sharing lists among groups of people (households, students, and small teams). Collaborators can work on shared lists in real time while the backend automatically handles duplicate item merging, overdue task escalation, and recurring item schedules.

> **Platforms in scope:** a web client (desktop and mobile browsers) and a mobile app built with **Kotlin Multiplatform + Compose Multiplatform**, sharing one Kotlin codebase (`composeApp`) compiled for **Android** and **iOS** (`iosApp`).

---

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [Core Features](#2-core-features)
3. [Technology Stack](#3-technology-stack)
4. [System Architecture & Diagrams](#4-system-architecture--diagrams)
5. [Database Schema](#5-database-schema)
6. [Business Rules & Automation](#6-business-rules--automation)
7. [REST API Reference](#7-rest-api-reference)
8. [Security & Data Hygiene](#8-security--data-hygiene)
9. [Getting Started (Local Development)](#9-getting-started-local-development)
10. [Project Structure](#10-project-structure)

---

## 1. Project Overview

- **One backend for every client:** Plain PHP 8+ endpoint scripts running on Apache (XAMPP) expose a JSON API backed by the MariaDB database `shared_lists_db` (5 relational tables).
- **Two clients:**
  - **Web:** HTML5, CSS3, and vanilla JavaScript, served from the same origin as the API.
  - **Mobile:** Kotlin Multiplatform (KMP) with Compose Multiplatform. UI, view models, networking, and validation are written once in Kotlin (`composeApp`) and compiled for Android and iOS. The iOS target (`iosApp`) exists to satisfy the course requirement for an iOS app target in the repository; it wraps the shared Compose UI and is not tested or graded on a physical iPhone.
- **Server-side domain logic:** Permission checks, duplicate item merging, overdue escalation, recurring schedules, and concurrent edit handling are enforced by the PHP controllers so all clients behave consistently.

---

## 2. Core Features

### 2.1 Accounts

- **Register** with name, email, and password (`PASSWORD_BCRYPT`).
- **Log in** with email and password, starting a PHP session (`$_SESSION['user_id']`).
- **Log out** and session validation (`me`).

### 2.2 Lists & Categories

- **Lists:** name, optional description, category, owner, creation date, and last-update timestamp.
- **Categories:** nine built-in categories shared by all users (_Shopping_, _Groceries_, _Household Chores_, _Travel_, _Study_, _Work_, _Events_, _Gift Ideas_, _Personal_; `id` 1–9) plus custom categories defined by individual users.
- **Main Dashboard:** displays all lists owned by or shared with the user, showing each list's name, category, total number of items, and completion progress. Supports searching by name, filtering by category, and sorting by name, creation date, or recent activity.

### 2.3 Items

| Field (column)                         | Values                                | Description                            |
| :------------------------------------- | :------------------------------------ | :------------------------------------- |
| `name`                                 | Text (`VARCHAR(150)`)                 | Item name (required)                   |
| `description`                          | Text (`TEXT`, nullable)               | Optional item details                  |
| `quantity`                             | Decimal (`DECIMAL(10,2)`)             | Item amount (default `1.00`)           |
| `unit`                                 | Text (`VARCHAR(50)`)                  | Unit of measurement (default `pcs`)    |
| `priority`                             | `Low`, `Medium`, `High`               | Task priority (default `Medium`)       |
| `status`                               | `Pending`, `Completed`, `Overdue`     | Current item state (default `Pending`) |
| `due_date`                             | Date & time (`DATETIME`, nullable)    | Optional deadline                      |
| `notes`                                | Text (`TEXT`, nullable)               | Additional free-form notes             |
| `assigned_to_user_id`                  | Integer FK (nullable)                 | Collaborator assigned to the item      |
| `is_recurring` / `recurring_frequency` | `0`/`1`, `Daily`, `Weekly`, `Monthly` | One-time or recurring schedule         |

- Completed items are visually distinguished from pending ones.
- Users can filter items within a list by **status**, **priority**, or **assigned collaborator**.

### 2.4 Extra Views

- **My Items:** collects all items assigned to the signed-in user across all owned and shared lists, sorted by `due_date`.
- **Calendar:** week and month views displaying scheduled items across accessible lists, allowing `Owner` and `Editor` users to reschedule items directly by changing their `due_date`.

### 2.5 Collaboration & Real-Time Updates

- **Invitations & Permissions:** list owners invite collaborators by email address. After accepting the invitation and signing in, collaborators access the list as either **Viewer** (read-only) or **Editor** (add, modify, complete, and delete items). Owners can change collaborator permissions or revoke access.
- **Real-Time Synchronization:** active list views automatically refresh in the background so changes made by one collaborator are reflected for all users viewing the same list without manual page reloads.
- **Conflict Handling:** concurrent modifications to the same item are checked against `updated_at` so conflicting updates are handled consistently without unintended data loss.

---

## 3. Technology Stack

| Tier / Concern     | Technology                                   | Details                                                                                                                                |
| :----------------- | :------------------------------------------- | :------------------------------------------------------------------------------------------------------------------------------------- |
| **Web Client**     | HTML5, CSS3, Vanilla JS                      | Fetch API (`credentials: "same-origin"`), dynamic `BASE_PATH` (`/shared-lists`), safe DOM rendering (`textContent`).                   |
| **Mobile Client**  | Kotlin Multiplatform + Compose Multiplatform | Shared UI, ViewModels, Ktor Client (`OkHttp` on Android, `Darwin` on iOS) with persistent cookie storage, and `iosApp` target.         |
| **Web Server**     | Apache 2.4 (XAMPP)                           | Serves static web files and executes PHP endpoint scripts in `api/`.                                                                   |
| **Backend**        | PHP 8.2+ (Plain PHP)                         | Procedural endpoint scripts in `api/` calling OOP controller classes in `api/controllers/`.                                            |
| **Authentication** | Native PHP Sessions                          | `session_start()` storing `$_SESSION['user_id']` and `$_SESSION['user_name']`.                                                         |
| **Database**       | MariaDB / MySQL (InnoDB)                     | 5 relational tables (`utf8mb4_unicode_ci`), accessed via `Database` singleton (`config/Database.php`) using `PDO` prepared statements. |

---

## 4. System Architecture & Diagrams

### 4.1 Three-Tier Architecture

```mermaid
graph TD
    subgraph Clients["Presentation Tier (Clients)"]
        Web["Web Client<br/>public/ (HTML5 / CSS3 / JS)"]
        Android["Android App<br/>composeApp (Kotlin)"]
        IOS["iOS App Target<br/>iosApp + composeApp (Kotlin)"]
    end

    subgraph Backend["Business Logic Tier (Apache + PHP)"]
        Endpoints["Endpoint scripts<br/>api/auth.php, categories.php, lists.php,<br/>items.php, collaborators.php"]
        Controllers["Controllers (api/controllers/)<br/>AuthController, CategoryController,<br/>ListController, ItemController, CollaboratorController"]
        Database["Database singleton<br/>config/Database.php (PDO)"]
        Sessions[("PHP session store<br/>$_SESSION['user_id']")]
    end

    subgraph Data["Data Tier"]
        DB[("MariaDB<br/>shared_lists_db (5 tables)")]
    end

    Web -->|"HTTP / JSON + session cookie"| Endpoints
    Android -->|"HTTP / JSON + session cookie"| Endpoints
    IOS -->|"HTTP / JSON + session cookie"| Endpoints
    Endpoints --> Controllers --> Database
    Endpoints -.->|"session_start()"| Sessions
    Database ==>|"PDO Prepared Statements"| DB
```

### 4.2 Backend Class Diagram (PHP)

```mermaid
classDiagram
    direction LR

    class auth_php["api/auth.php"] {
        <<endpoint>>
    }
    class categories_php["api/categories.php"] {
        <<endpoint>>
    }
    class lists_php["api/lists.php"] {
        <<endpoint>>
    }
    class items_php["api/items.php"] {
        <<endpoint>>
    }
    class collaborators_php["api/collaborators.php"] {
        <<endpoint>>
    }

    class Database {
        -Database instance$
        -PDO connection
        -string host
        -string db_name
        -string username
        -string password
        -__construct()
        +getInstance()$ Database
        +getConnection() PDO
    }

    class AuthController {
        -PDO db
        +__construct()
        +register(array data) void
        +login(array data) void
        +logout() void
        +me() void
    }

    class CategoryController {
        -PDO db
        +__construct()
        +getCategories(int userId) array
        +createCategory(int userId, string name) int
        +updateCategory(int userId, int categoryId, string name) bool
        +deleteCategory(int userId, int categoryId) bool
    }

    class ListController {
        -PDO db
        +__construct()
        +getUserLists(int userId) array
        +createList(int userId, int categoryId, string name, ?string description) int
        +updateList(int userId, int listId, int categoryId, string name, ?string description) bool
        +deleteList(int userId, int listId) bool
    }

    class ItemController {
        -PDO db
        +__construct()
        -getUserRoleOnList(int userId, int listId) ?string
        +getListItems(int userId, int listId, ?string status, ?string priority, ?string assignedTo) ?array
        +getMyItems(int userId) array
        +getCalendarItems(int userId, string from, string to) array
        +createItem(int userId, int listId, string name, float quantity, string unit, ?string description, string priority, ?string dueDate, ?string notes, ?int assignedToUserId, int isRecurring, ?string recurringFrequency, string status) ?array
        +updateItem(int userId, int itemId, string name, float quantity, string unit, ?string description, string priority, string status, ?string dueDate, ?string notes, ?int assignedToUserId, int isRecurring, ?string recurringFrequency, ?string clientUpdatedAt) string
        +deleteItem(int userId, int itemId, ?float quantityToRemove) ?array
    }

    class CollaboratorController {
        -PDO db
        +__construct()
        +getCollaborators(int userId, int listId) ?array
        +inviteCollaborator(int userId, int listId, string email, string role) bool
        +updateRole(int userId, int collaboratorId, string role) bool
        +removeCollaborator(int userId, int collaboratorId) bool
        +getUserInvitations(int userId) array
        +acceptInvitation(int userId, int collaboratorId) bool
    }

    auth_php --> AuthController
    categories_php --> CategoryController
    lists_php --> ListController
    items_php --> ItemController
    collaborators_php --> CollaboratorController
    AuthController ..> Database : uses
    CategoryController ..> Database : uses
    ListController ..> Database : uses
    ItemController ..> Database : uses
    CollaboratorController ..> Database : uses
```

### 4.3 Web Client Architecture (JavaScript)

```mermaid
graph TD
    subgraph WebClient["Web Client (public/js/)"]
        AuthJS["auth.js<br/>Login & Registration Forms"]
        CreateListJS["create-list.js<br/>Create List & Initial Items"]
        DashboardJS["dashboard.js<br/>Dashboard Cards, Inline Editing,<br/>My Items, Calendar & Polling"]
        BasePath["BASE_PATH Resolver<br/>/shared-lists/api/"]
    end

    subgraph API["PHP REST Endpoints"]
        AuthEP["api/auth.php"]
        ListsEP["api/lists.php"]
        ItemsEP["api/items.php"]
        CatEP["api/categories.php"]
        CollabEP["api/collaborators.php"]
    end

    AuthJS --> BasePath
    CreateListJS --> BasePath
    DashboardJS --> BasePath

    BasePath -->|"fetch() + Session Cookie"| AuthEP
    BasePath -->|"fetch() + Session Cookie"| ListsEP
    BasePath -->|"fetch() + Session Cookie"| ItemsEP
    BasePath -->|"fetch() + Session Cookie"| CatEP
    BasePath -->|"fetch() + Session Cookie"| CollabEP
```

- All user-supplied values are rendered safely using `textContent` and DOM APIs (`createElement`) rather than `innerHTML`.
- Requests use `credentials: "same-origin"` so the PHP session cookie is sent automatically without CORS overhead.

### 4.4 Mobile Client Class Diagram (Kotlin Multiplatform)

```mermaid
classDiagram
    direction TB

    namespace commonMain {
        class App {
            <<Composable>>
        }
        class AuthViewModel {
            +state StateFlow~AuthUiState~
            +login(email, password)
            +register(name, email, password)
            +logout()
        }
        class ListsViewModel {
            +state StateFlow~ListsUiState~
            +load(search, categoryId, sort)
            +createList(name, categoryId)
        }
        class ListDetailViewModel {
            +state StateFlow~ListDetailUiState~
            +startPolling()
            +stopPolling()
            +addItem(draft)
            +updateItem(itemId, changedFields)
            +deleteItem(itemId)
        }
        class MyItemsViewModel {
            +state StateFlow~MyItemsUiState~
            +refresh()
        }
        class CalendarViewModel {
            +state StateFlow~CalendarUiState~
            +loadRange(from, to)
            +reschedule(itemId, dueDate)
        }
        class AuthRepository {
            +login(email, password) UserDto
            +register(name, email, password) UserDto
            +me() UserDto
            +logout()
        }
        class ListRepository {
            +getLists(search, categoryId, sort) List~ListDto~
            +createList(name, description, categoryId) ListDto
        }
        class ItemRepository {
            +getItems(listId) List~ItemDto~
            +addItem(listId, draft) AddItemResult
            +updateItem(itemId, changedFields) ItemDto
            +deleteItem(itemId)
            +myItems() List~ItemDto~
            +calendar(from, to) List~ItemDto~
        }
        class ApiClient {
            -HttpClient http
            +get(script, query) JsonElement
            +post(script, query, body) JsonElement
            +patch(script, query, body) JsonElement
            +delete(script, query)
        }
        class PersistentCookiesStorage {
            +get(url) List~Cookie~
            +addCookie(url, cookie)
        }
        class ApiConfig {
            <<expect>>
            +baseUrl String
        }
    }

    namespace androidMain {
        class MainActivity {
            +onCreate()
        }
        class ApiConfigAndroid {
            <<actual>>
        }
    }

    namespace iosMain {
        class MainViewController {
            <<function>>
        }
        class ApiConfigIos {
            <<actual>>
        }
    }

    namespace iosApp {
        class iOSApp {
            <<SwiftUI, generated>>
        }
        class ContentView {
            <<SwiftUI, generated>>
        }
    }

    MainActivity --> App : setContent
    iOSApp --> ContentView
    ContentView --> MainViewController : UIViewControllerRepresentable
    MainViewController --> App : ComposeUIViewController
    App --> AuthViewModel
    App --> ListsViewModel
    App --> ListDetailViewModel
    App --> MyItemsViewModel
    App --> CalendarViewModel
    AuthViewModel --> AuthRepository
    ListsViewModel --> ListRepository
    ListDetailViewModel --> ItemRepository
    MyItemsViewModel --> ItemRepository
    CalendarViewModel --> ItemRepository
    AuthRepository --> ApiClient
    ListRepository --> ApiClient
    ItemRepository --> ApiClient
    ApiClient --> PersistentCookiesStorage : HttpCookies plugin
    ApiClient --> ApiConfig
    ApiConfigAndroid ..|> ApiConfig
    ApiConfigIos ..|> ApiConfig
```

### 4.5 Sequence Diagram: Login & PHP Session

```mermaid
sequenceDiagram
    autonumber
    participant Client as Client (Web / Mobile)
    participant EP as api/auth.php
    participant Auth as AuthController
    participant DB as MariaDB
    participant Store as PHP Session Store

    Client->>EP: POST auth.php?action=login { email, password }
    EP->>Auth: login(data)
    Auth->>DB: SELECT id, name, email, password_hash FROM users WHERE email = ?
    DB-->>Auth: user row
    Auth->>Auth: password_verify(password, password_hash)
    alt Password valid
        Auth->>Store: session_regenerate_id(true), set $_SESSION['user_id']
        Auth-->>EP: 200 user payload
        EP-->>Client: 200 OK + Set-Cookie (PHPSESSID)
    else Invalid credentials
        Auth-->>EP: 401 Unauthorized
        EP-->>Client: 401 { "error": "Invalid email or password" }
    end
    Client->>EP: Subsequent requests with Session Cookie
    EP->>Store: session_start() -> read $_SESSION['user_id']
```

### 4.6 Sequence Diagram: Adding an Item with Deduplication

```mermaid
sequenceDiagram
    autonumber
    actor User
    participant Client as Client (Web / Mobile)
    participant EP as api/items.php
    participant Items as ItemController
    participant DB as MariaDB

    User->>Client: Enter "Milk", quantity 2, unit "pcs" and submit
    Client->>EP: POST items.php { list_id: 12, name: "Milk", quantity: 2, unit: "pcs" }
    EP->>Items: createItem(userId, 12, ...)
    Items->>Items: getUserRoleOnList(userId, 12)
    alt Role is owner or editor
        Items->>DB: SELECT id, quantity FROM items WHERE list_id = 12 AND status = 'Pending' AND name = 'Milk' AND unit = 'pcs'
        alt Matching Pending item exists
            DB-->>Items: existing item (id: 57, quantity: 1.00)
            Items->>DB: UPDATE items SET quantity = quantity + 2 WHERE id = 57
            Items-->>EP: merged item id 57
            EP-->>Client: 200 { "message": "Item quantity merged", "id": 57, "merged": true }
        else No matching item
            DB-->>Items: no rows
            Items->>DB: INSERT INTO items (...) VALUES (...)
            Items-->>EP: new item id
            EP-->>Client: 201 { "message": "Item created", "id": 58 }
        end
    else Role is viewer or null
        Items-->>EP: null
        EP-->>Client: 403 { "error": "Forbidden" }
    end
```

---

## 5. Database Schema

Database `shared_lists_db` (`utf8mb4_unicode_ci`). All `id` and foreign-key columns are `INT UNSIGNED`; timestamps are stored in UTC.

```mermaid
erDiagram
    USERS ||--o{ LISTS : "owns"
    USERS |o--o{ CATEGORIES : "creates"
    USERS |o--o{ LIST_COLLABORATORS : "joins as"
    USERS |o--o{ ITEMS : "is assigned"
    CATEGORIES ||--o{ LISTS : "groups"
    LISTS ||--o{ LIST_COLLABORATORS : "is shared via"
    LISTS ||--o{ ITEMS : "contains"

    USERS {
        int id PK
        varchar email UK "varchar(191)"
        varchar password_hash "varchar(255), bcrypt"
        varchar name "varchar(100)"
        datetime created_at
    }

    CATEGORIES {
        int id PK
        varchar name "varchar(100)"
        int user_id FK "NULL for default categories"
        datetime created_at
    }

    LISTS {
        int id PK
        int owner_id FK
        int category_id FK "NOT NULL"
        varchar name "varchar(150)"
        text description "nullable"
        datetime created_at
        timestamp updated_at "auto ON UPDATE"
    }

    LIST_COLLABORATORS {
        int id PK
        int list_id FK
        varchar invited_email "varchar(191)"
        int user_id FK "NULL until account exists"
        enum role "Viewer, Editor"
        enum status "Pending, Accepted"
        datetime created_at
    }

    ITEMS {
        int id PK
        int list_id FK
        int assigned_to_user_id FK "nullable"
        varchar name "varchar(150)"
        text description "nullable"
        decimal quantity "decimal(10,2), default 1.00"
        varchar unit "varchar(50), default pcs"
        enum priority "Low, Medium, High"
        enum status "Pending, Completed, Overdue"
        datetime due_date "nullable"
        text notes "nullable"
        tinyint is_recurring "0 or 1"
        varchar recurring_frequency "Daily, Weekly, Monthly or NULL"
        datetime created_at
        timestamp updated_at "auto ON UPDATE"
    }
```

### Referential Integrity

- Deleting a **list** (`lists`) cascades to its `items` and `list_collaborators`.
- Deleting a **user** (`users`) cascades to their owned `lists`, custom `categories`, and `list_collaborators` records, while setting `items.assigned_to_user_id` to `NULL`.
- Default categories (`id` 1–9) have `user_id = NULL` and are available to all users.

---

## 6. Business Rules & Automation

### 6.1 Item Status Lifecycle

```mermaid
stateDiagram-v2
    direction LR
    [*] --> Pending : Created (no due date or future due date)
    [*] --> Overdue : Created with past due date
    Pending --> Overdue : Due date passes (automatic escalation)
    Overdue --> Pending : Due date rescheduled to future or cleared
    Pending --> Completed : Marked completed (one-time item)
    Overdue --> Completed : Marked completed (one-time item)
    Pending --> Pending : Recurring item completed (due_date advanced)
    Overdue --> Pending : Recurring item completed (due_date advanced)
    Completed --> Pending : Reopened
```

### 6.2 Roles & Permissions

| Action                                            | Viewer | Editor | Owner |
| :------------------------------------------------ | :----: | :----: | :---: |
| View list, its items, and accepted collaborators  |  Yes   |  Yes   |  Yes  |
| Add, edit, complete, and delete items             |   No   |  Yes   |  Yes  |
| Reschedule items in Calendar                      |   No   |  Yes   |  Yes  |
| Assign items / be assigned to items               |   No   |  Yes   |  Yes  |
| Edit list name, description, and category         |   No   |   No   |  Yes  |
| Delete the list                                   |   No   |   No   |  Yes  |
| Invite collaborators, change roles, revoke access |   No   |   No   |  Yes  |

### 6.3 Smart Deduplication & Partial Quantity Handling

- When a user adds an item whose `name`, `unit` (case-insensitive), and `status` (`Pending` or `Completed`) match an existing item in the same list, the system merges them into the existing record by summing their `quantity` values instead of creating a duplicate row.
- Partial item completion or removal is supported by decrementing the quantity on the `Pending` item via `DELETE /api/items.php?id={id}&quantity={amount}` and recording the completed portion via `POST /api/items.php` with `"status": "Completed"`.

### 6.4 Overdue Escalation

- If an item with a `due_date` is not completed before its deadline passes, the server marks its `status` as `Overdue` and increases its priority by one level (`Low` → `Medium`, `Medium` → `High`, `High` remains `High`).

### 6.5 Recurring Items

- For items with `is_recurring = 1` and a defined `recurring_frequency` (`Daily`, `Weekly`, `Monthly`), marking the item as completed automatically advances its `due_date` to the next scheduled occurrence and resets its `status` to `Pending`.

### 6.6 Real-Time Synchronization & Conflict Handling

- Active clients periodically fetch updates in the background so changes appear for all collaborators viewing the same list without refreshing the page.
- Concurrent updates to the same item are validated against `updated_at` (`409 Conflict` if modified in the meantime) to prevent unintended data loss.

---

## 7. REST API Reference

Base URL (XAMPP local development): `http://localhost/shared-lists/api/`

All request and response bodies use `Content-Type: application/json; charset=utf-8`. Every endpoint except `auth.php?action=register` and `auth.php?action=login` requires an active PHP session (`$_SESSION['user_id']`) and returns `401 Unauthorized` otherwise.

### 7.1 Endpoints

| Method          | Endpoint                                  | Parameters / JSON Body                                                                                                                                                                              | Success Response                                                                                       | Error Codes                |
| :-------------- | :---------------------------------------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :----------------------------------------------------------------------------------------------------- | :------------------------- |
| `POST`          | `auth.php?action=register`                | Body: `{ "name", "email", "password" }`                                                                                                                                                             | `201` `{ "message", "user_id" }`                                                                       | `400`, `405`, `409`        |
| `POST`          | `auth.php?action=login`                   | Body: `{ "email", "password" }`                                                                                                                                                                     | `200` `{ "message", "user": { "id", "email", "name" } }`                                               | `400`, `401`, `405`        |
| `POST`          | `auth.php?action=logout`                  | —                                                                                                                                                                                                   | `200` `{ "message": "Logged out" }`                                                                    | `401`, `405`               |
| `GET`           | `auth.php?action=me`                      | —                                                                                                                                                                                                   | `200` `{ "user": { "id", "email", "name" } }`                                                          | `401`                      |
| `GET`           | `categories.php`                          | —                                                                                                                                                                                                   | `200` `{ "categories": [ ... ] }`                                                                      | `401`                      |
| `POST`          | `categories.php`                          | Body: `{ "name" }`                                                                                                                                                                                  | `201` `{ "message", "id" }`                                                                            | `400`, `401`, `409`        |
| `PUT` / `PATCH` | `categories.php?id={id}`                  | Query `id`, Body: `{ "name" }`                                                                                                                                                                      | `200` `{ "message": "Category updated" }`                                                              | `400`, `401`, `403`, `404` |
| `DELETE`        | `categories.php?id={id}`                  | Query `id`                                                                                                                                                                                          | `200` `{ "message": "Category deleted" }`                                                              | `400`, `401`, `403`, `404` |
| `GET`           | `lists.php`                               | Optional query: `search`, `category_id`, `sort`                                                                                                                                                     | `200` `{ "lists": [ ... ] }`                                                                           | `401`, `405`               |
| `POST`          | `lists.php`                               | Body: `{ "name", "category_id", "description"? }`                                                                                                                                                   | `201` `{ "message", "id" }`                                                                            | `400`, `401`, `500`        |
| `PUT` / `PATCH` | `lists.php?id={id}`                       | Query `id`, Body: `{ "name", "category_id", "description"? }`                                                                                                                                       | `200` `{ "message": "List updated" }`                                                                  | `400`, `401`, `403`, `404` |
| `DELETE`        | `lists.php?id={id}`                       | Query `id`                                                                                                                                                                                          | `200` `{ "message": "List deleted" }`                                                                  | `400`, `401`, `403`, `404` |
| `GET`           | `items.php?list_id={id}`                  | Query `list_id`, optional: `status`, `priority`, `assigned_to`                                                                                                                                      | `200` `{ "items": [ ... ] }`                                                                           | `400`, `401`, `403`        |
| `GET`           | `items.php?view=my`                       | Query `view=my`                                                                                                                                                                                     | `200` `{ "items": [ ... ] }`                                                                           | `401`                      |
| `GET`           | `items.php?view=calendar`                 | Query `view=calendar&from={date}&to={date}`                                                                                                                                                         | `200` `{ "items": [ ... ] }`                                                                           | `400`, `401`               |
| `POST`          | `items.php`                               | Body: `{ "list_id", "name", "quantity"?, "unit"?, "description"?, "priority"?, "status"?, "due_date"?, "notes"?, "assigned_to_user_id"?, "is_recurring"?, "recurring_frequency"? }`                 | `201` `{ "message", "id" }` or `200` `{ "message", "id", "merged": true }`                             | `400`, `401`, `403`, `500` |
| `PUT` / `PATCH` | `items.php?id={id}`                       | Query `id`, Body: `{ "name", "quantity"?, "unit"?, "description"?, "priority"?, "status"?, "due_date"?, "notes"?, "assigned_to_user_id"?, "is_recurring"?, "recurring_frequency"?, "updated_at"? }` | `200` `{ "message": "Item updated" }`                                                                  | `400`, `401`, `403`, `409` |
| `DELETE`        | `items.php?id={id}`                       | Query `id`, optional query `quantity` (decrements quantity if less than current)                                                                                                                    | `200` `{ "message": "Item deleted", "deleted": true }` or `{ "deleted": false, "remaining_quantity" }` | `400`, `401`, `403`        |
| `GET`           | `collaborators.php?list_id={id}`          | Query `list_id`                                                                                                                                                                                     | `200` `{ "collaborators": [ ... ] }`                                                                   | `400`, `401`, `403`        |
| `POST`          | `collaborators.php?list_id={id}`          | Query `list_id`, Body: `{ "email", "role" }`                                                                                                                                                        | `201` `{ "message": "Invitation sent" }`                                                               | `400`, `401`, `403`, `409` |
| `PUT` / `PATCH` | `collaborators.php?id={id}`               | Query `id`, Body: `{ "role" }`                                                                                                                                                                      | `200` `{ "message": "Role updated" }`                                                                  | `400`, `401`, `403`, `404` |
| `DELETE`        | `collaborators.php?id={id}`               | Query `id`                                                                                                                                                                                          | `200` `{ "message": "Access revoked" }`                                                                | `400`, `401`, `403`, `404` |
| `GET`           | `collaborators.php?action=invitations`    | —                                                                                                                                                                                                   | `200` `{ "invitations": [ ... ] }`                                                                     | `401`                      |
| `POST`          | `collaborators.php?action=accept&id={id}` | Query `id`                                                                                                                                                                                          | `200` `{ "message": "Invitation accepted" }`                                                           | `400`, `401`, `404`        |

## 7.2 Standard Error Response

```json
{
  "error": "Descriptive error message"
}
```

---

## 8. Security & Data Hygiene

- **Password Hashing:** Passwords are hashed using `password_hash(..., PASSWORD_BCRYPT)` and verified with `password_verify()`.
- **Session Protection:** `session_regenerate_id(true)` is called on login to prevent session fixation.
- **SQL Injection Prevention:** All queries use `PDO` prepared statements with bound parameters (`PDO::ATTR_EMULATE_PREPARES => false`).
- **XSS Prevention:** User-supplied text is rendered in JavaScript via `textContent` and safe DOM element APIs, never `innerHTML`.
- **Repository Data Hygiene:** `database/shared_lists_db.sql` contains only the schema structure for the 5 tables and the 9 default categories — no personal user accounts or password hashes are committed to the repository.

---

## 9. Project Structure

```text
shared-lists/
├── api/
│   ├── auth.php                 # Registration, login, logout, and session check
│   ├── categories.php           # Default & custom categories endpoint
│   ├── lists.php                # Lists CRUD, search, filter, and sort endpoint
│   ├── items.php                # Items CRUD, My Items, and Calendar views
│   ├── collaborators.php        # Invitations and role management
│   └── controllers/             # Backend business logic & SQL queries
│       ├── AuthController.php
│       ├── CategoryController.php
│       ├── ListController.php
│       ├── ItemController.php
│       └── CollaboratorController.php
├── config/
│   └── Database.php             # PDO singleton connection
├── database/
│   └── shared_lists_db.sql      # Schema of 5 tables + 9 default categories
├── public/                      # Web client (HTML, CSS, JS)
│   └── js/
│       ├── auth.js              # Login & registration form handler
│       ├── create-list.js       # List creation with initial items
│       └── dashboard.js         # Dashboard cards & inline item editing
├── mobile/                      # Kotlin Multiplatform project (Android & iOS)
│   ├── composeApp/              # Shared Kotlin UI, ViewModels, and Ktor client
│   └── iosApp/                  # Xcode project wrapping the shared Compose UI
└── README.md
```
