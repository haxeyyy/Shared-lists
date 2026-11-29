# Shared Lists – Task & List Management System

Shared Lists is a multi-platform application for creating, organizing and sharing lists between multiple users: families, students and small teams. Collaborators work on the same list at the same time; the server merges duplicate shopping items, escalates overdue tasks and advances recurring chores automatically.

> **Platforms in scope:** a web client (any modern desktop or mobile browser) and a mobile app built with **Kotlin Multiplatform + Compose Multiplatform**, which produces an Android app and an iOS app target from one shared Kotlin code base. There is no desktop application; desktop users use the web client.

---

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [Target Audience & Use Cases](#2-target-audience--use-cases)
3. [Core Features](#3-core-features)
4. [Technology Stack](#4-technology-stack)
5. [System Architecture & Diagrams](#5-system-architecture--diagrams)
6. [Business Rules](#6-business-rules)
7. [Synchronization & Concurrent Edits (v1)](#7-synchronization--concurrent-edits-v1)
8. [REST API](#8-rest-api)
9. [Security](#9-security)
10. [Getting Started (Development)](#10-getting-started-development)
11. [Project Structure](#11-project-structure)
12. [Known Limitations, Out of Scope & Future v2](#12-known-limitations-out-of-scope--future-v2)

---

## 1. Project Overview

- **One backend for every client.** Plain PHP endpoint scripts running on Apache (XAMPP) expose a JSON API backed by the MariaDB database `shared_lists_db` (5 tables). The database is the single source of truth.
- **Two clients.**
  - **Web:** HTML5, CSS3 and vanilla JavaScript, served from the same origin as the API.
  - **Mobile:** Kotlin Multiplatform (KMP) with Compose Multiplatform. UI, view models, networking and validation are written once in Kotlin (`composeApp`) and compiled for Android and iOS. The iOS target (`iosApp`) exists because the course requires an iOS app target in the repository; it is not tested or graded on a physical iPhone.
- **Business rules live on the server.** Deduplication, overdue escalation, recurrence, status normalization and permission checks are enforced by the PHP controllers, so every client behaves identically. Clients validate input only for usability.
- **Simple synchronization.** Authentication uses standard PHP sessions (session cookie). Clients stay up to date by periodically re-fetching the full state of what is on screen ([Section 7](#7-synchronization--concurrent-edits-v1)).

---

## 2. Target Audience & Use Cases

- **Households:** shared shopping and grocery lists, assigning household chores.
- **Students:** group assignments, shared study plans, tracking deadlines.
- **Teams:** simple task delegation, tracking work deliverables.
- **Events & Travel:** vacation packing lists, party planning, gift ideas.

---

## 3. Core Features

### 3.1 Accounts

- **Register** with name, email and password. The account can be used immediately; there is no email verification in v1.
- **Log in** with email and password. The server starts a PHP session and returns a session cookie; every later request is authenticated by that cookie.
- **Log out** destroys the session.
- **Me** returns the currently signed-in user (used by clients at startup to check whether the session is still valid).

### 3.2 Lists & Categories

- **Lists:** name, optional description, category (required), owner, creation date and last-update time.
- **Categories:** nine default categories shared by all users (Shopping, Groceries, Household Chores, Travel, Study, Work, Events, Gift Ideas, Personal; ids 1–9) plus custom categories that are private to the user who created them. A list uses either a default category or a custom category of the list's owner. New lists default to *Personal* in the UI.
- **Search, filter, sort:** case-insensitive substring search by name, filter by category, sort by creation date or name (ascending or descending). Applies to every list the user can access, owned or shared.

### 3.3 Items

| Field (column)                              | Values                                                | Rules                                                              |
| :------------------------------------------ | :---------------------------------------------------- | :----------------------------------------------------------------- |
| **Name** (`name`)                           | Text, 1–150 characters                                | Required; whitespace is trimmed and collapsed                      |
| **Description** (`description`)            | Text, optional, up to 2000 characters                 | Short details shown under the name in the list                     |
| **Quantity** (`quantity`)                   | Decimal > 0, up to 2 decimal places                   | Default `1.00`                                                     |
| **Unit** (`unit`)                           | Text, 1–50 characters                                 | Default `pcs`; stored trimmed and lowercased; the UI suggests `pcs`, `kg`, `g`, `l`, `ml`, `pack` |
| **Priority** (`priority`)                   | `Low`, `Medium`, `High`                               | Default `Medium`; chosen by the user                               |
| **Status** (`status`)                       | `Pending`, `Completed`, `Overdue`                     | Clients set `Pending` or `Completed`; only the server sets `Overdue` |
| **Due date** (`due_date`)                   | Date and time, optional                               | Stored in UTC ([6.6](#66-dates-and-times))                         |
| **Recurring** (`is_recurring`, `recurring_frequency`) | Off, or `Daily`, `Weekly`, `Monthly`        | Recurring items require a due date                                 |
| **Assignee** (`assigned_to_user_id`)        | A list member with the Editor or Owner role, optional | Validated by the server                                            |
| **Notes** (`notes`)                         | Text, optional, up to 2000 characters                 | Longer free-form remarks, shown in the item's detail view          |

Clients may hide Quantity and Unit for categories where they carry no meaning (for example Household Chores); the server still stores the defaults.

### 3.4 Automation

Summary only; the exact rules are in [Section 6](#6-business-rules).

- **Smart Deduplication:** adding an item whose name and unit (both case-insensitive) match an open item in the same list increases that item's quantity instead of creating a duplicate.
- **Overdue Escalation:** when the due date passes and the item is not completed, its status becomes `Overdue` and it is displayed and sorted one priority level higher (Low → Medium → High; High stays High). The priority chosen by the user is preserved and applies again as soon as the item is no longer overdue. Overdue status is evaluated whenever items are fetched or updated; there is no background job.
- **Recurring Items:** completing a recurring item moves the same item to its next due date with status `Pending`.

### 3.5 Collaboration & Synchronization

- **Invitations & roles:** owners invite collaborators by email as **Viewer** (read-only) or **Editor** (add, edit, complete and delete items). No email is sent; the invitee sees the invitation in the app. Full matrix in [6.1](#61-roles--permissions).
- **Periodic refresh:** while a list is open, the client re-fetches the list and all its items every 10 seconds; other screens refresh every 30 seconds and on demand.
- **Concurrent edits:** v1 has no conflict detection. Clients send only the fields the user changed, so two users editing *different* fields of the same item do not overwrite each other; if they edit the *same* field, the later save wins ([7.2](#72-concurrent-edits-last-write-wins)).

### 3.6 Extra Views

- **My Items:** all non-completed items assigned to the current user across all accessible lists, sorted by due date ascending (items without a due date last), then by effective priority descending.
- **Calendar:** week and month views of all items with a due date in all accessible lists, with an "assigned to me" filter. Owners and Editors can reschedule an item by changing its due date; items from lists where the user is a Viewer are read-only. Weeks start on Monday (ISO 8601).

---

## 4. Technology Stack

| Tier / Concern       | Technology                                                                      | Reason for Selection                                                                                     |
| :------------------- | :------------------------------------------------------------------------------ | :------------------------------------------------------------------------------------------------------- |
| **Web client**       | HTML5, CSS3, vanilla JavaScript (ES modules), Fetch API                         | No build step; served from the same origin as the API, so the session cookie works without CORS         |
| **Mobile client**    | Kotlin Multiplatform + Compose Multiplatform (Android and iOS targets)           | UI and logic written once in Kotlin; Android app plus the required iOS target without hand-written Swift |
| **Web server**       | Apache 2.4 (XAMPP)                                                               | Bundled with XAMPP; runs the PHP endpoint scripts and serves the static web client                       |
| **Backend**          | PHP 8.2 or newer, plain PHP (no framework, no Composer dependencies)             | Endpoint scripts in `api/` call controller classes in `controllers/`                                     |
| **Authentication**   | Native PHP sessions (`session_start()`, `$_SESSION['user_id']`, session cookie) | Built into PHP; no token storage or extra tables                                                         |
| **Database**         | MariaDB (bundled with XAMPP), InnoDB, `utf8mb4_unicode_ci`                       | Transactions and foreign keys                                                                            |
| **Database access**  | PDO (`pdo_mysql`) with prepared statements, singleton `Database` class           | Parameterized queries prevent SQL injection; one connection per request                                  |

> **Versions:** the project database was exported from MariaDB 10.4.32 with PHP 8.2.12, the versions bundled with the current XAMPP installer (8.2.12). This is acceptable for local development. PHP 8.2 receives security fixes only until 31 Dec 2026 and MariaDB 10.4 is past its end of life, so any public deployment must use a supported PHP (8.3+) and a supported MariaDB LTS (10.11+).

### 4.1 Mobile Libraries (Kotlin Multiplatform)

| Concern                    | Choice                                                                                   |
| :------------------------- | :--------------------------------------------------------------------------------------- |
| Shared UI                  | Compose Multiplatform, Material 3                                                        |
| Navigation                 | Navigation for Compose Multiplatform                                                     |
| State                      | Multiplatform `ViewModel` (AndroidX Lifecycle), Kotlin Coroutines, `StateFlow`            |
| Networking                 | Ktor Client with the `HttpCookies` plugin; OkHttp engine on Android, Darwin engine on iOS |
| Serialization              | kotlinx.serialization (`ignoreUnknownKeys = true`)                                       |
| Date and time              | kotlinx-datetime (`java.time` is not available in `commonMain`)                          |
| Session cookie persistence | Custom `CookiesStorage` backed by multiplatform DataStore                                |
| Platform-specific values   | `expect`/`actual` declarations (for example the API base URL)                            |

The Ktor `HttpCookies` plugin keeps cookies in memory by default, which would sign the user out on every app restart; the custom persistent storage prevents that.

### 4.2 Platform Decisions

- **Web:** primary client for desktop and for any device without the app.
- **Android:** built from `mobile/composeApp` and run on emulators and Android phones.
- **iOS:** the `mobile/iosApp` target satisfies the course requirement for an iOS app target. It contains only the Xcode project and the template-generated SwiftUI entry point (`iOSApp.swift`, `ContentView.swift`) that hosts the shared Compose UI; all UI and logic come from `composeApp`. Building or running the iOS target requires macOS with Xcode. It is not tested on a physical iPhone.
- **Desktop:** no dedicated app; the web client covers desktop browsers.

---

## 5. System Architecture & Diagrams

### 5.1 Overall Architecture (Three-Tier Model)

Apache serves the static web client from `public/` and executes the endpoint scripts in `api/`. Each endpoint script starts the session, checks the signed-in user and calls a controller; controllers run SQL through the shared `Database` (PDO) connection.

```mermaid
graph TD
    subgraph Clients["Presentation Tier (Clients)"]
        Web["Web Client<br/>public/ (HTML5 / CSS3 / JS)"]
        Android["Android App<br/>composeApp (Kotlin)"]
        IOS["iOS App Target<br/>iosApp + composeApp (Kotlin)"]
    end

    subgraph Backend["Business Logic Tier (Apache + PHP 8.2+, XAMPP)"]
        Endpoints["Endpoint scripts<br/>api/auth.php, categories.php, lists.php,<br/>items.php, collaborators.php"]
        Controllers["Controllers<br/>Auth, Category, List,<br/>Item, Collaborator"]
        Database["Database singleton<br/>PDO"]
        Sessions[("PHP session store<br/>session files")]
    end

    subgraph Data["Data Tier"]
        DB[("MariaDB<br/>shared_lists_db, 5 tables")]
    end

    Web -->|"HTTP(S) / JSON + session cookie, same origin"| Endpoints
    Android -->|"HTTP(S) / JSON + session cookie"| Endpoints
    IOS -->|"HTTP(S) / JSON + session cookie"| Endpoints
    Endpoints --> Controllers --> Database
    Endpoints -.->|"session_start()"| Sessions
    Database ==>|"Prepared statements"| DB
```

### 5.2 Database Schema (Entity-Relationship Diagram)

Database `shared_lists_db` as defined in `database/shared_lists_db.sql`. All `id` and foreign-key columns are `INT UNSIGNED`; all date-time values are UTC ([6.6](#66-dates-and-times)).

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
        int user_id FK "NULL until an account with this email exists"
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

### 5.3 Constraints, Indexes and Referential Actions

**Defined in the schema**

| Table                | Constraint / Index                                                                    | Effect                                                                  |
| :------------------- | :------------------------------------------------------------------------------------ | :---------------------------------------------------------------------- |
| `users`              | `UNIQUE (email)`                                                                      | One account per email                                                   |
| `categories`         | `INDEX (user_id)`, `user_id → users ON DELETE CASCADE`                                | Custom categories are removed with their creator                        |
| `lists`              | `INDEX (owner_id)`, `owner_id → users ON DELETE CASCADE`                              | Owned lists are removed with their owner                                |
| `lists`              | `category_id NOT NULL`, `INDEX (category_id)`, `category_id → categories` (no `ON DELETE` clause, so `RESTRICT`) | Every list has a category; a category that is still used cannot be deleted ([6.8](#68-deletion)) |
| `list_collaborators` | `UNIQUE (list_id, invited_email)`, `INDEX (user_id)`                                  | One invitation per email per list                                       |
| `list_collaborators` | `list_id → lists ON DELETE CASCADE`, `user_id → users ON DELETE CASCADE`              |                                                                         |
| `items`              | `INDEX (list_id)`, `INDEX (assigned_to_user_id)`, `INDEX (due_date)`, `INDEX (status)` | List view, My Items, Calendar, overdue refresh                         |
| `items`              | `list_id → lists ON DELETE CASCADE`, `assigned_to_user_id → users ON DELETE SET NULL` | Items are removed with their list; assignments are cleared when a user is deleted |

All tables use InnoDB, `utf8mb4` and the case-insensitive collation `utf8mb4_unicode_ci`.

**Enforced in PHP only** (the schema has no constraint for these; recommended migrations are in [Section 12](#12-known-limitations-out-of-scope--future-v2)):

- `quantity > 0`.
- `is_recurring = 1` requires `recurring_frequency` ∈ {`Daily`, `Weekly`, `Monthly`} and a `due_date`; `is_recurring = 0` requires `recurring_frequency = NULL`.
- `unit` and `invited_email` are stored trimmed and lowercased.
- Custom category names are unique per user (case-insensitive) and must not equal a default category name.
- `ENUM` columns receive only the exact values listed in the ERD; the controllers validate them before every write instead of relying on the server's SQL mode.

### 5.4 Backend Class Diagram (PHP)

Endpoint scripts in `api/` read the HTTP method, query parameters and JSON body, call `AuthController` to resolve the signed-in user, then call the matching controller method and print the JSON response. Controllers in `controllers/` contain the business rules and the SQL.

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
        -PDO connection
        +getInstance()$ Database
        +getConnection() PDO
    }

    class AuthController {
        +startSession()$
        +register(name, email, password) array
        +login(email, password) array
        +logout()
        +me() array
        +requireUser() int
    }

    class CategoryController {
        +getCategories(userId) array
        +createCategory(userId, name) array
        +renameCategory(userId, categoryId, name) array
        +deleteCategory(userId, categoryId)
    }

    class ListController {
        +getLists(userId, search, categoryId, sort, order) array
        +getList(userId, listId) array
        +createList(userId, name, description, categoryId) array
        +updateList(userId, listId, data) array
        +deleteList(userId, listId)
        +getRole(userId, listId) string
        +requireRole(userId, listId, minRole) string
    }

    class ItemController {
        +getItems(userId, listId, status) array
        +getMyItems(userId, includeCompleted) array
        +getCalendarItems(userId, from, to, assignedToMe) array
        +addItem(userId, listId, data) array
        +updateItem(userId, itemId, data) array
        +deleteItem(userId, itemId)
        -refreshOverdue(listIds, now)
        -normalizeStatus(item, now) string
        -findMergeCandidate(listId, data) array
        -nextDueDate(item, now) string
    }

    class CollaboratorController {
        +getCollaborators(userId, listId) array
        +invite(userId, listId, email, role) array
        +updateRole(userId, collaboratorId, role) array
        +remove(userId, collaboratorId)
        +getMyInvitations(userId) array
        +accept(userId, collaboratorId) array
        +decline(userId, collaboratorId)
    }

    auth_php --> AuthController
    categories_php --> AuthController : requireUser
    categories_php --> CategoryController
    lists_php --> AuthController : requireUser
    lists_php --> ListController
    items_php --> AuthController : requireUser
    items_php --> ItemController
    collaborators_php --> AuthController : requireUser
    collaborators_php --> CollaboratorController
    ItemController --> ListController : requireRole
    CollaboratorController --> ListController : requireRole
    AuthController ..> Database : uses
    CategoryController ..> Database : uses
    ListController ..> Database : uses
    ItemController ..> Database : uses
    CollaboratorController ..> Database : uses
```

### 5.5 Web Client Class Diagram (JavaScript)

```mermaid
classDiagram
    direction TB

    class App {
        +init()
        +navigate(string hash)
    }

    class Session {
        -object currentUser
        +load() Promise
        +login(email, password) Promise
        +register(name, email, password) Promise
        +logout() Promise
    }

    class ApiClient {
        -string baseUrl
        +get(script, params) Promise
        +post(script, params, body) Promise
        +patch(script, params, body) Promise
        +delete(script, params) Promise
    }

    class RefreshManager {
        -number intervalMs
        -number failures
        +start(fetchFn, intervalMs)
        +refreshNow()
        +stop()
        -nextDelay() number
    }

    class ListsView {
        +render(lists)
    }

    class ItemsView {
        +render(list, items, myRole)
    }

    class MyItemsView {
        +render(items)
    }

    class CalendarView {
        +render(items, range)
        +onReschedule(item, dueDate)
    }

    App --> Session
    App --> ApiClient
    App --> RefreshManager
    App --> ListsView
    App --> ItemsView
    App --> MyItemsView
    App --> CalendarView
    Session --> ApiClient
    RefreshManager ..> ApiClient : re-fetches full state
```

- The session cookie is `HttpOnly`, so JavaScript never reads it; `fetch` sends it automatically because the web client and the API share the same origin.
- Routing is hash-based (`#/lists/12`), so Apache needs no rewrite rules for client routes.
- All user-supplied text is rendered with `textContent`, never `innerHTML` ([Section 9](#9-security)).

### 5.6 Mobile Client Class Diagram (Kotlin Multiplatform)

Everything except the platform entry points lives in `commonMain` and is shared by Android and iOS.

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
            +getItems(listId) ListStateDto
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

Polling runs in `viewModelScope` and only while the screen is visible (lifecycle-aware collection in Compose Multiplatform), so it stops when the app goes to the background on both platforms.

### 5.7 Sequence Diagram: Adding an Item with Deduplication

```mermaid
sequenceDiagram
    autonumber
    actor User
    participant Client as Client (Web / Mobile)
    participant EP as api/items.php
    participant Auth as AuthController
    participant Lists as ListController
    participant Items as ItemController
    participant DB as MariaDB

    User->>Client: Enter "Milk", 2, pcs and tap Add
    Client->>EP: POST items.php?list_id=12 with session cookie
    EP->>Auth: requireUser()
    Auth-->>EP: user_id from $_SESSION
    EP->>Items: addItem(userId, 12, data)
    Items->>Lists: requireRole(userId, 12, Editor)
    Lists-->>Items: OK
    Items->>DB: SELECT open non-recurring item with same name and unit in list 12
    alt Candidate found and merge conditions met
        DB-->>Items: item 57 (Milk, 1.00 pcs)
        Items->>DB: UPDATE items SET quantity = quantity + 2 WHERE id = 57
        Items-->>EP: merged item 57
        EP-->>Client: 200, merged=true, item 57 (quantity 3)
    else No candidate
        DB-->>Items: no rows
        Items->>DB: INSERT INTO items (...)
        Items-->>EP: new item
        EP-->>Client: 201, merged=false, new item
    end
    Client->>User: Show the updated list
```

### 5.8 Sequence Diagram: Login and Session

```mermaid
sequenceDiagram
    autonumber
    participant Client as Client (Web / Mobile)
    participant EP as api/auth.php
    participant Auth as AuthController
    participant DB as MariaDB
    participant Store as PHP session store

    Client->>EP: POST auth.php?action=login with email and password
    EP->>Auth: login(email, password)
    Auth->>DB: SELECT id, name, password_hash FROM users WHERE email = ?
    DB-->>Auth: user row
    Auth->>Auth: password_verify()
    alt Password correct
        Auth->>Store: session_regenerate_id(true), set user_id
        Auth-->>EP: user
        EP-->>Client: 200 user, Set-Cookie SLSESSID
    else Wrong email or password
        Auth-->>EP: failure
        EP-->>Client: 401 INVALID_CREDENTIALS
    end
    Client->>EP: Any later request with Cookie SLSESSID
    EP->>Store: session_start(), read user_id, session_write_close()
```

---

## 6. Business Rules

### 6.1 Roles & Permissions

| Action                                                   | Viewer | Editor | Owner |
| :------------------------------------------------------- | :----: | :----: | :---: |
| View the list, its items and its accepted members        |  Yes   |  Yes   |  Yes  |
| Add, edit, complete, reopen and delete items             |   No   |  Yes   |  Yes  |
| Reschedule items in the Calendar                         |   No   |  Yes   |  Yes  |
| Be assigned to items                                     |   No   |  Yes   |  Yes  |
| Assign items to members                                  |   No   |  Yes   |  Yes  |
| Edit list name, description and category                 |   No   |   No   |  Yes  |
| Delete the list                                          |   No   |   No   |  Yes  |
| Invite, remove, change roles, see pending invitations    |   No   |   No   |  Yes  |
| Leave the list                                           |  Yes   |  Yes   |  No   |

- The owner is stored in `lists.owner_id`, not in `list_collaborators`; only collaborators with status `Accepted` count as members. The API reports the caller's role as `Owner`, `Editor` or `Viewer` (`my_role`).
- A user who is not a member receives `404 Not Found` for the list and its items, so the existence of a list is never disclosed. A member whose role is too low receives `403 Forbidden`.
- Every item operation looks up the item's list first and then checks the role with `ListController::requireRole()`; an item ID alone never grants access.
- The owner cannot leave a list; the owner can only delete it.

### 6.2 Item Status Lifecycle

```mermaid
stateDiagram-v2
    direction LR
    [*] --> Pending : created, no due date or due date in the future
    [*] --> Overdue : created with a due date in the past
    Pending --> Overdue : due date passed, applied on the next fetch or update
    Overdue --> Pending : due date moved to the future or removed
    Pending --> Completed : completed
    Overdue --> Completed : completed
    Completed --> Pending : reopened
    Completed --> Overdue : reopened with a past due date
```

- Clients may send only `Pending` or `Completed`. On every write the server normalizes the status: an item that is not completed and whose `due_date` is in the past becomes `Overdue`; an `Overdue` item whose `due_date` is removed or moved to the future becomes `Pending`.
- Items nobody edits become `Overdue` the next time any client fetches them ([6.4](#64-overdue-escalation)).
- **Recurring items never stay `Completed`:** completing one moves it straight back to `Pending` with the next due date ([6.5](#65-recurring-items)).
- The schema does not record who completed an item or when; `updated_at` shows only the time of the last change of any kind.
- The server's clock (UTC) is the only clock used for status decisions; client clocks are never trusted.

### 6.3 Smart Deduplication

A new item is merged into an existing item `E` of the same list only if **all** of the following hold:

1. `E.status` is `Pending` or `Overdue`.
2. The names are equal after normalization (whitespace trimmed, internal runs of whitespace collapsed to one space). The comparison uses the `utf8mb4_unicode_ci` collation and is therefore case- and accent-insensitive: "Milk" = "milk", "Café" = "cafe".
3. The units are equal. Units are stored trimmed and lowercased, so "Pcs" and "pcs" match, but "pc" and "pcs" do not.
4. Neither `E` nor the new item is recurring (`is_recurring = 0`).
5. The new item's due date is empty or equal to `E.due_date`.
6. The new item's assignee is empty or equal to `E`'s assignee.

If condition 5 or 6 fails, a separate item is created: a different deadline or a different person means a different task.

**Effect of a merge:**

- `E.quantity` increases by the new quantity in a single statement (`SET quantity = quantity + ?`), so concurrent merges never lose an increment. If the result would exceed 99,999,999.99 (the `DECIMAL(10,2)` maximum), the request fails with `422` and nothing changes.
- `E.priority` becomes the higher of the two priorities.
- Non-empty description and notes of the new item are appended to `E.description` and `E.notes` on a new line; all other fields of `E` are kept.
- The API responds `200` with `"merged": true` and the merged item. A normal insert responds `201` with `"merged": false`.

**Scope and limits:**

- Deduplication runs only when an item is created. Renaming, changing the unit or reopening an item does not trigger a merge.
- If several candidates exist (possible after a rename or reopen), the oldest one (lowest `id`) is used.
- The candidate lookup and the insert are separate statements without a lock. If two users add the same item within the same instant, two items can be created; this is a known v1 limitation ([Section 12](#12-known-limitations-out-of-scope--future-v2)).

### 6.4 Overdue Escalation

- An item is overdue when its status is not `Completed`, it has a `due_date`, and `due_date` is earlier than or equal to the current server time.
- **Dynamic evaluation (no background job).** Before any endpoint returns items, `ItemController::refreshOverdue()` updates exactly the lists it is about to return:

  ```sql
  UPDATE items
  SET status = 'Overdue'
  WHERE list_id IN (...) AND status = 'Pending'
    AND due_date IS NOT NULL AND due_date <= :now_utc
  ```

  Every write also normalizes the status of the item it changes ([6.2](#62-item-status-lifecycle)). The update is idempotent: it changes only rows whose due date has passed and leaves all other rows untouched.
- **Escalation is derived, not destructive.** `items.priority` always holds the priority chosen by the user and is never modified by automation. The API returns an additional field `effective_priority`: one level higher than `priority` while the item is `Overdue` (capped at `High`), otherwise equal to `priority`.
- MariaDB stores an `ENUM` as its position in the list (`Low` = 1, `Medium` = 2, `High` = 3), and `priority + 0` returns that number. The effective priority is therefore computed in SQL as:

  ```sql
  ELT(LEAST(priority + 0 + (status = 'Overdue'), 3), 'Low', 'Medium', 'High') AS effective_priority
  ```

  All sorting by priority (My Items, list views) uses `ORDER BY LEAST(priority + 0 + (status = 'Overdue'), 3) DESC`. Sorting by the `priority` column itself also follows the list order (Low < Medium < High), not the alphabet.
- Escalation is exactly one level, however long the item has been overdue. High stays High.
- When the item stops being overdue (completed, rescheduled into the future or due date removed), its effective priority returns to the user's priority automatically.
- If a user changes the priority of an overdue item, they change the base priority; the displayed value is that priority plus one level.

### 6.5 Recurring Items

- An item is recurring when `is_recurring = 1`. `recurring_frequency` is then one of `Daily`, `Weekly`, `Monthly`, and a `due_date` is required. For a non-recurring item `recurring_frequency` is `NULL`. The API accepts and returns both fields; setting `is_recurring` to `false` clears the frequency.
- **On completion of a recurring item:**
  1. `due_date` is advanced by the interval (1 day, 7 days or 1 month) repeatedly until it is later than the current time. Occurrences missed while the item was overdue are skipped, not stacked.
  2. `status` becomes `Pending`.
- **Monthly recurrence** adds one calendar month and clamps the day to the length of the target month (31 Jan → 28 Feb). Do not use PHP's `modify('+1 month')`: it overflows (31 January + 1 month = 3 March in a non-leap year).
- *Example:* a weekly item due Monday 2 Nov 2026, 16:00 UTC is completed late, on Wednesday 11 Nov. Monday 9 Nov is already in the past, so the next due date is Monday 16 Nov, 16:00 UTC.
- Recurring items are never merged by deduplication.
- **v1 limitations** (the schema stores no recurrence anchor, no time zone and no completion record):
  - After a month-end clamp the day of month does not recover: 31 Jan → 28 Feb → 28 Mar.
  - Intervals are added in UTC, so in time zones with daylight-saving time the local due time shifts by one hour after a DST change (for example 18:00 becomes 19:00 in Europe/Athens).
  - The UI cannot show who completed the last occurrence or when.

### 6.6 Dates and Times

- All date-time values are stored in UTC. `Database` runs `SET time_zone = '+00:00'` right after connecting, and the PHP code calls `date_default_timezone_set('UTC')`. This matters for this schema in particular: the `DEFAULT current_timestamp()` values of `created_at` and the `TIMESTAMP` columns `updated_at` are written and read in the connection's time zone, so without this setting they would be in the server's local time.
- The API transmits date-time values as ISO 8601 with the `Z` suffix (`2026-11-22T21:00:00Z`). Controllers convert the database format (`2026-11-22 21:00:00`) in both directions.
- **Date-only deadlines:** when the user picks a date without a time, the client sends 23:59 of that day in the user's local time, converted to UTC.
- Clients always display times in the device's time zone. Collaborators in different time zones see the same moment in their own local time.
- **Calendar queries:** the client converts its local week or month boundaries to UTC and sends them as `from` and `to`; the server returns items with `from <= due_date < to`. The maximum range is 42 days (a six-week month grid).

### 6.7 Invitations & Membership

- Only the owner can invite. The email is trimmed and lowercased. Inviting the owner, or an email that already has an invitation or membership on the list, returns `409` (the schema enforces `UNIQUE (list_id, invited_email)`).
- If an account with that email exists, `user_id` is filled in immediately; otherwise registration fills it in for every invitation addressed to the new account's email.
- No email is sent in v1. The invitee sees pending invitations in the app (`GET collaborators.php?action=invitations`) after signing in.
- **Accept:** status becomes `Accepted` and the user becomes a member. **Decline:** the invitation row is deleted (the schema has no `Declined` status); the owner can invite the same address again.
- The owner can change a member's role or remove them; any member can leave. Removing or leaving deletes the `list_collaborators` row. When a member is removed, leaves, or is downgraded to Viewer, all their assignments in that list are cleared in the same transaction.
- Members see the names and roles of accepted members only. Email addresses of other members and pending invitations are visible only to the owner.
- **Trust assumption:** because email addresses are not verified in v1, an invitation is delivered to whoever registered that address. See [Section 9](#9-security).

### 6.8 Deletion

- **Items** are deleted permanently with SQL `DELETE`. Other clients see the item disappear on their next refresh. An update of an item that no longer exists returns `404`, and the client shows "This item was deleted by another user".
- **Lists** can be deleted only by the owner. `DELETE` cascades to the list's items and collaborators. Collaborators' clients receive `404` on their next refresh and remove the list from their screen.
- **Custom categories** can be renamed or deleted only by their creator. The foreign key `lists.category_id` has no `ON DELETE` action, so MariaDB rejects deleting a category that lists still use. The API therefore first moves every list that uses it to the default category *Personal* (id 9), then deletes the category, in one transaction. Default categories cannot be renamed or deleted.

### 6.9 Input Limits

Limits marked *column* are the column sizes of the schema; the others are application limits.

| Field                | Limit                                                                                       |
| :------------------- | :------------------------------------------------------------------------------------------ |
| User name            | 1–100 characters (*column*)                                                                 |
| Email                | Valid format, at most 191 characters (*column*), unique (case-insensitive)                  |
| Password             | 8–72 bytes (72 bytes is the input limit of bcrypt, used by `PASSWORD_DEFAULT`)              |
| List name            | 1–150 characters (*column*)                                                                 |
| List description     | At most 1000 characters                                                                     |
| Category name        | 1–100 characters (*column*), unique per user (case-insensitive), must not equal a default category name |
| Item name            | 1–150 characters (*column*), after normalization                                            |
| Item description     | At most 2000 characters                                                                     |
| Quantity             | Greater than 0, at most 99,999,999.99, at most 2 decimal places (*column*)                  |
| Unit                 | 1–50 characters (*column*)                                                                  |
| Notes                | At most 2000 characters                                                                     |
| Search query         | At most 100 characters                                                                      |

---

## 7. Synchronization & Concurrent Edits (v1)

### 7.1 Full-State Refresh

v1 keeps clients up to date by re-fetching the complete state of the current screen with ordinary `GET` requests. There are no revision numbers and no change feed.

```mermaid
sequenceDiagram
    autonumber
    participant Client as Client (Web / Mobile)
    participant EP as api/items.php
    participant Items as ItemController
    participant DB as MariaDB

    loop Every 10 s while the list is on screen, and on manual refresh
        Client->>EP: GET items.php?list_id=12 with session cookie
        EP->>Items: getItems(userId, 12, all)
        Items->>DB: UPDATE pending items of list 12 whose due date passed to Overdue
        Items->>DB: SELECT list 12, caller role, all items
        DB-->>Items: rows
        Items-->>EP: list, my_role, items
        EP-->>Client: 200 full state
        Client->>Client: Replace the displayed items, keep any open edit form
    end
```

| Screen                     | Request                                                       | Interval                  |
| :------------------------- | :------------------------------------------------------------ | :------------------------ |
| Open list                  | `GET items.php?list_id={id}`                                  | Every 10 s and on demand  |
| Lists overview             | `GET lists.php`                                               | Every 30 s and on demand  |
| My Items                   | `GET items.php?view=my`                                       | Every 30 s and on demand  |
| Calendar                   | `GET items.php?view=calendar&from=…&to=…`                     | Every 30 s and on demand  |

- **Pause when hidden:** the web client stops refreshing while `document.hidden` is true (Page Visibility API); the mobile app stops when the screen is no longer visible. Both refresh immediately when they become visible again.
- **Do not overwrite the user's input:** a refresh updates the displayed list but never replaces the content of an edit form the user has open.
- **Errors:** exponential backoff 10 → 20 → 40 → 60 seconds (cap) with ±20 % random jitter, reset after the first success. `401` means the session expired: the client shows the login screen. `404` on a list means it was deleted or access was revoked: the client closes it and removes it locally.
- **Role changes** take effect on the next refresh, because every list response includes the caller's current role (`my_role`).
- **Cost:** an open list costs one request every 10 seconds per client, and its response contains all items of that list. This is sufficient for lists of a few hundred items.

### 7.2 Concurrent Edits: Last Write Wins

- v1 has **no optimistic locking**. The server applies every valid update in arrival order.
- **Clients send only changed fields.** An item `PATCH` contains only the fields the user actually changed, never the whole item. Two users who change different fields of the same item therefore do not overwrite each other. Sending the full item would silently undo the other user's changes and is not allowed.
- If two users change the **same** field, the later request wins and the earlier change is lost without a warning. The next refresh shows both users the final value.
- An update or delete of an item that another user has already deleted returns `404`.
- Revision-based conflict detection (`409 Conflict`) and incremental sync are planned for v2 ([Section 12](#12-known-limitations-out-of-scope--future-v2)).

---

## 8. REST API

### 8.1 Conventions

- **Base URL (XAMPP development):** `http://localhost/shared-lists/api/`. Each resource is one PHP script; the operation is selected by the HTTP method and the query parameters `id`, `list_id`, `action` and `view`.
- **Authentication:** PHP session cookie (`SLSESSID`), set by `auth.php?action=login`. The web client sends it automatically (same origin); the mobile client stores it through the Ktor `HttpCookies` plugin. Every endpoint except register and login requires a signed-in session and returns `401` otherwise.
- **Request bodies:** `POST` and `PATCH` bodies are JSON with `Content-Type: application/json`. Requests that change data and use any other content type are rejected with `415` (this is also part of the CSRF protection in [Section 9](#9-security)). PHP reads the body from `php://input`, because `$_POST` is empty for JSON.
- **Field names** are the column names of the schema (`due_date`, `is_recurring`, `recurring_frequency`, `assigned_to_user_id`, …), in `snake_case`.
- **Enumerations** use exactly the values stored in the database, with capital first letters: `Low`/`Medium`/`High`, `Pending`/`Completed`/`Overdue`, `Viewer`/`Editor`, `Daily`/`Weekly`/`Monthly`. The API rejects any other spelling with `422`.
- **JSON types are converted by the controllers before `json_encode`.** PDO returns `DECIMAL` columns as strings and `TINYINT` columns as integers, so `quantity` is cast to a number and `is_recurring` to a boolean. A string `"3.00"` or a number `1` in place of `true` would break Kotlin clients that expect a number or a boolean. Date-time values are converted to ISO 8601 UTC ([6.6](#66-dates-and-times)).
- **PATCH** changes only the fields that are sent; `null` clears a nullable field. Unknown fields are rejected with `422`.
- **Compatibility:** there is no API version in the URL. Installed mobile apps cannot be force-updated, so response changes must be additive (new fields only); the mobile client ignores unknown fields.
- **Errors** always have the same shape:

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "Quantity must be greater than 0.",
    "fields": { "quantity": "must_be_positive" }
  }
}
```

| Status | Meaning                                                                 |
| :----- | :---------------------------------------------------------------------- |
| `200`  | Success (also: item merged into an existing one)                        |
| `201`  | Resource created                                                        |
| `204`  | Success, no body                                                        |
| `400`  | Malformed JSON or missing required parameter                            |
| `401`  | Not signed in, session expired, or wrong email or password              |
| `403`  | Member of the list, but the role is too low                             |
| `404`  | Resource does not exist **or** the caller is not a member               |
| `405`  | HTTP method not supported by this endpoint                              |
| `409`  | Email already registered, or duplicate invitation                       |
| `415`  | Data-changing request without `Content-Type: application/json`          |
| `422`  | Validation failed                                                       |
| `500`  | Server error (no internal details in the body)                          |

### 8.2 Endpoints

Paths are relative to the base URL.

| Method   | Path                                                                  | Minimum role          | Description                                                                 |
| :------- | :-------------------------------------------------------------------- | :-------------------- | :-------------------------------------------------------------------------- |
| `POST`   | `auth.php?action=register`                                            | Public                | Body `{ name, email, password }` → `201` user; email taken → `409`           |
| `POST`   | `auth.php?action=login`                                               | Public                | Body `{ email, password }` → `200` user and session cookie; wrong credentials → `401` |
| `POST`   | `auth.php?action=logout`                                              | Signed in             | Destroy the session → `204`                                                 |
| `GET`    | `auth.php?action=me`                                                  | Signed in             | Current user, or `401` if the session is not valid                          |
| `GET`    | `categories.php`                                                      | Signed in             | Default categories and the caller's custom categories                       |
| `POST`   | `categories.php`                                                      | Signed in             | Body `{ name }`: create a custom category                                   |
| `PATCH`  | `categories.php?id={id}`                                              | Creator               | Body `{ name }`: rename a custom category                                   |
| `DELETE` | `categories.php?id={id}`                                              | Creator               | Move its lists to *Personal*, then delete → `204`                           |
| `GET`    | `lists.php?search=&category_id=&sort=created_at\|name&order=asc\|desc` | Signed in            | Accessible lists, each with `my_role`                                       |
| `GET`    | `lists.php?id={id}`                                                   | Viewer                | List details and `my_role`                                                  |
| `POST`   | `lists.php`                                                           | Signed in             | Body `{ name, description, category_id }`; the caller becomes owner         |
| `PATCH`  | `lists.php?id={id}`                                                   | Owner                 | Edit name, description, category                                            |
| `DELETE` | `lists.php?id={id}`                                                   | Owner                 | Delete the list, its items and collaborators → `204`                        |
| `GET`    | `collaborators.php?list_id={id}`                                      | Viewer                | Accepted members; the owner also sees emails and pending invitations        |
| `POST`   | `collaborators.php?list_id={id}`                                      | Owner                 | Body `{ email, role }`: invite                                              |
| `PATCH`  | `collaborators.php?id={collaborator_id}`                              | Owner                 | Body `{ role }`: change role                                                |
| `DELETE` | `collaborators.php?id={collaborator_id}`                              | Owner, or that member | Remove a member, revoke an invitation, or leave the list → `204`            |
| `GET`    | `collaborators.php?action=invitations`                                | Signed in             | The caller's pending invitations                                            |
| `POST`   | `collaborators.php?action=accept&id={collaborator_id}`                | Invitee               | Accept an invitation → `200`                                                |
| `POST`   | `collaborators.php?action=decline&id={collaborator_id}`               | Invitee               | Decline: the invitation is deleted → `204`                                  |
| `GET`    | `items.php?list_id={id}&status=all\|open\|completed`                  | Viewer                | Full state: list, `my_role` and items; default `all` (`open` = `Pending` + `Overdue`) |
| `GET`    | `items.php?view=my&include_completed=0`                               | Signed in             | My Items                                                                    |
| `GET`    | `items.php?view=calendar&from=&to=&assigned_to_me=0`                  | Signed in             | Items with `from <= due_date < to` in accessible lists, range ≤ 42 days    |
| `POST`   | `items.php?list_id={id}`                                              | Editor                | Add an item → `201` created or `200` merged                                 |
| `PATCH`  | `items.php?id={id}`                                                   | Editor                | Update the changed fields only → `200`                                      |
| `DELETE` | `items.php?id={id}`                                                   | Editor                | Delete permanently → `204`                                                  |

Sorting parameters are matched against a fixed whitelist on the server; they are never inserted into SQL as received.

### 8.3 Examples

**Log in**

```http
POST /shared-lists/api/auth.php?action=login HTTP/1.1
Host: localhost
Content-Type: application/json

{ "email": "anna@example.com", "password": "correct-horse-7" }
```

```http
HTTP/1.1 200 OK
Set-Cookie: SLSESSID=k3j9...; path=/shared-lists/; HttpOnly; SameSite=Lax
Content-Type: application/json

{ "user": { "id": 4, "name": "Anna", "email": "anna@example.com" } }
```

**Add an item that is merged into an existing one**

```http
POST /shared-lists/api/items.php?list_id=12 HTTP/1.1
Host: localhost
Cookie: SLSESSID=k3j9...
Content-Type: application/json

{
  "name": "Milk",
  "description": null,
  "quantity": 2,
  "unit": "pcs",
  "priority": "Medium",
  "due_date": null,
  "is_recurring": false,
  "recurring_frequency": null,
  "assigned_to_user_id": null,
  "notes": null
}
```

```json
{
  "merged": true,
  "item": {
    "id": 57,
    "list_id": 12,
    "assigned_to_user_id": null,
    "name": "Milk",
    "description": null,
    "quantity": 3,
    "unit": "pcs",
    "priority": "Medium",
    "effective_priority": "Medium",
    "status": "Pending",
    "due_date": null,
    "notes": null,
    "is_recurring": false,
    "recurring_frequency": null,
    "created_at": "2026-11-20T08:15:00Z",
    "updated_at": "2026-11-22T21:00:00Z"
  }
}
```

**Full state of a list** (items abridged to one)

```http
GET /shared-lists/api/items.php?list_id=12 HTTP/1.1
Host: localhost
Cookie: SLSESSID=k3j9...
```

```json
{
  "list": {
    "id": 12,
    "owner_id": 4,
    "category_id": 2,
    "name": "Weekly groceries",
    "description": null,
    "created_at": "2026-11-01T10:00:00Z",
    "updated_at": "2026-11-18T17:42:00Z"
  },
  "my_role": "Editor",
  "items": [
    {
      "id": 64,
      "list_id": 12,
      "assigned_to_user_id": 4,
      "name": "Pay electricity bill",
      "description": null,
      "quantity": 1,
      "unit": "pcs",
      "priority": "Medium",
      "effective_priority": "High",
      "status": "Overdue",
      "due_date": "2026-11-20T21:59:00Z",
      "notes": "Account number is on the paper bill",
      "is_recurring": true,
      "recurring_frequency": "Monthly",
      "created_at": "2026-09-20T09:00:00Z",
      "updated_at": "2026-11-21T06:30:00Z"
    }
  ]
}
```

---

## 9. Security

- **Session configuration.** Every endpoint calls `AuthController::startSession()`, which sets the cookie parameters before `session_start()`:
  - name `SLSESSID` and path `/shared-lists/`, so the cookie does not collide with other applications on the same `localhost` (several XAMPP projects using the default `PHPSESSID` with path `/` would share sessions);
  - `HttpOnly`, `SameSite=Lax`, and `Secure` whenever the request arrives over HTTPS;
  - lifetime 7 days for both the cookie and `session.gc_maxlifetime`. On a shared server, use a dedicated `session.save_path`: PHP's session garbage collector of any other application that uses the same directory deletes session files older than *its own* `gc_maxlifetime`.
- **Session fixation:** `session_regenerate_id(true)` on login. **Logout:** clear `$_SESSION`, `session_destroy()`, and expire the cookie.
- **Session locking:** PHP's default file session handler locks the session file for the whole request, which would serialize parallel requests from the same client (for example several refreshes at once). Endpoints therefore call `session_write_close()` right after reading `$_SESSION['user_id']`; only login and logout keep the session open for writing.
- **CSRF:** the session cookie is `SameSite=Lax`, so browsers do not send it with cross-site `POST`, `PATCH` or `DELETE` requests. In addition, data-changing requests must use `Content-Type: application/json` (otherwise `415`): HTML forms cannot send that content type, and cross-site JavaScript would need a CORS preflight that the API never approves. `GET` requests never change user data (the overdue refresh in [6.4](#64-overdue-escalation) only applies a derived status).
- **Passwords:** `password_hash()` with `PASSWORD_DEFAULT` (bcrypt; the stored hashes start with `$2y$10$`), `password_verify()`, and `password_needs_rehash()` on login. Login answers "invalid email or password" without saying which one was wrong.
- **Authorization:** enforced in the controllers on every operation, including resolution of item → list ([6.1](#61-roles--permissions)). Assignees are validated as members with Editor or Owner role.
- **SQL injection:** PDO prepared statements for every value, `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` and `charset=utf8mb4` in the DSN. Identifiers that cannot be bound as parameters (`ORDER BY` column and direction) come from a whitelist. `%`, `_` and `\` in search input are escaped before use in `LIKE`.
- **XSS:** the web client inserts user content only through `textContent` and DOM APIs, never `innerHTML`. The Compose UI renders plain text and uses no WebView.
- **Error output:** XAMPP enables `display_errors` by default. A PHP warning printed into a response breaks JSON parsing in every client, and it can reveal file paths and SQL. Endpoints therefore set `display_errors` to `0`, log errors instead, and convert uncaught exceptions to a JSON `500` without internal details.
- **Files Apache must not serve.** The whole repository sits inside `htdocs`, and XAMPP allows directory listings. Required `.htaccess` rules (XAMPP enables `.htaccess` in `htdocs`):
  - in the repository root: `Options -Indexes` and `RedirectMatch 404 /\.git`;
  - in `controllers/`, `database/` and `mobile/`: `Require all denied`.
  Without them, the SQL dump, the Kotlin sources and the full Git history can be downloaded by anyone who can reach the server.
- **No personal data in the repository.** `database/shared_lists_db.sql` must contain only the schema and the nine default categories. Rows from `users` (email addresses and password hashes of test accounts) must not be committed; export with *Structure* for all tables and *Data* only for `categories`.
- **Database credentials** are constants in `controllers/Database.php`. The XAMPP default (`root` without a password) is for local development only; a shared or public server needs a dedicated database user with only `SELECT`, `INSERT`, `UPDATE` and `DELETE` privileges.
- **CORS:** not needed; the web client is same-origin and the mobile app is not a browser. The API sends no `Access-Control-Allow-Origin` header.
- **Accepted v1 risks** (see [Section 12](#12-known-limitations-out-of-scope--future-v2)):
  - **No email verification:** anyone can register with an email address they do not own and then receive and accept invitations sent to that address, gaining access to the invited list. Owners should invite only addresses whose account they have confirmed with the person.
  - **No rate limiting:** login attempts are not throttled, so weak passwords can be guessed by repeated attempts.
  - **No password reset:** a forgotten password can only be reset by an administrator, by writing a new `password_hash()` value into `users.password_hash`.

---

## 10. Getting Started (Development)

### 10.1 Prerequisites

- XAMPP with PHP 8.2 or newer (Apache and MySQL/MariaDB modules)
- Android Studio (latest stable) with the Kotlin Multiplatform plugin
- For the iOS target only: a Mac with Xcode

### 10.2 Backend and Database

1. Clone the repository into the XAMPP web root as `shared-lists`:
   - Windows: `C:\xampp\htdocs\shared-lists`
   - macOS: `/Applications/XAMPP/htdocs/shared-lists`
   - Linux: `/opt/lampp/htdocs/shared-lists`
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Create the database and import the dump. The dump creates tables but not the database itself. Either use phpMyAdmin (`http://localhost/phpmyadmin` → *New* → `shared_lists_db` with collation `utf8mb4_unicode_ci` → *Import* `database/shared_lists_db.sql`) or the command line (Windows paths shown):

   ```bash
   C:\xampp\mysql\bin\mysql -u root -e "CREATE DATABASE IF NOT EXISTS shared_lists_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   C:\xampp\mysql\bin\mysql -u root shared_lists_db < database\shared_lists_db.sql
   ```

   The dump creates the five tables and inserts the nine default categories (ids 1–9).
4. Check the connection constants (host, database name, user, password) at the top of `controllers/Database.php`. The XAMPP defaults are host `127.0.0.1`, user `root`, empty password, database `shared_lists_db`.
5. Add the `.htaccess` files listed in [Section 9](#9-security).
6. Open the web client at `http://localhost/shared-lists/public/` and register a user.

### 10.3 Mobile App (Kotlin Multiplatform)

1. Open the `mobile/` directory in Android Studio and let Gradle sync.
2. Set the API base URL in the `actual` declarations of `ApiConfig`:
   - Android emulator (`androidMain`): `http://10.0.2.2/shared-lists/api/`. `10.0.2.2` is the emulator's alias for the host computer's loopback address.
   - iOS simulator (`iosMain`): `http://localhost/shared-lists/api/`. The simulator shares the Mac's network.
   - Physical Android phone on the same Wi-Fi: `http://<computer-LAN-IP>/shared-lists/api/`. On Windows, allow Apache (`httpd.exe`) through the firewall for private networks.
3. **Cleartext HTTP in development.** Android blocks plain HTTP by default for apps targeting Android 9 or higher: the manifest references `@xml/network_security_config`; the version in `composeApp/src/androidMain/res/xml/` permits cleartext only for `10.0.2.2` and the development computer's LAN IP. iOS blocks plain HTTP through App Transport Security: add `NSAllowsLocalNetworking` under `NSAppTransportSecurity` in `iosApp/iosApp/Info.plist`. Remove both exceptions for any HTTPS deployment.
4. **Run on Android:** select the `composeApp` run configuration and an emulator or device.
5. **Run on iOS (macOS only):** open `mobile/iosApp/iosApp.xcodeproj` in Xcode and run it on a simulator, or use the iOS run configuration in Android Studio. On Windows or Linux the iOS framework cannot be linked or run; to make sure the iOS target still compiles, run `./gradlew :composeApp:linkDebugFrameworkIosSimulatorArm64` on a Mac or on a macOS CI runner before submission.

---

## 11. Project Structure

```text
shared-lists/
├── api/                            # endpoint scripts (one per resource)
│   ├── auth.php                    # register, login, logout, me
│   ├── categories.php
│   ├── lists.php
│   ├── items.php                   # items, My Items view, Calendar view
│   └── collaborators.php           # members and invitations
├── controllers/                    # included by the endpoint scripts
│   ├── Database.php                # PDO singleton and connection constants
│   ├── AuthController.php          # sessions, register, login, logout, me
│   ├── CategoryController.php
│   ├── ListController.php          # lists and role checks
│   ├── ItemController.php          # items, deduplication, overdue, recurrence
│   └── CollaboratorController.php
├── public/                         # static web client
│   ├── index.html
│   ├── css/
│   └── js/
│       ├── app.js                  # bootstrap and hash router
│       ├── api-client.js
│       ├── session.js
│       ├── refresh-manager.js
│       └── views/                  # lists, items, my-items, calendar
├── mobile/                         # Kotlin Multiplatform project (Gradle)
│   ├── composeApp/
│   │   └── src/
│   │       ├── commonMain/kotlin/  # shared Compose UI, ViewModels, repositories, ApiClient
│   │       ├── androidMain/        # MainActivity, ApiConfig (actual), network_security_config.xml
│   │       └── iosMain/kotlin/     # MainViewController, ApiConfig (actual)
│   ├── iosApp/                     # Xcode project with the generated SwiftUI entry point
│   ├── build.gradle.kts
│   └── settings.gradle.kts
├── database/
│   └── shared_lists_db.sql         # schema of the 5 tables and default categories
└── README.md
```

---

## 12. Known Limitations, Out of Scope & Future v2

**Deliberate v1 limitations**

- **No conflict detection.** Concurrent changes to the same field of the same item: the later save wins and the earlier one is lost without a warning ([7.2](#72-concurrent-edits-last-write-wins)).
- **Deduplication race.** Two simultaneous additions of the same item can create two items ([6.3](#63-smart-deduplication)).
- **Full-state polling.** Every refresh transfers the whole list; changes appear with up to 10 seconds of delay (30 seconds on other screens). There is no push.
- **No email verification, no password reset, no rate limiting** ([Section 9](#9-security)).
- **No completion record.** The schema does not store who completed an item or when.
- **Recurrence** drifts after month-end clamping and shifts by one hour across daylight-saving changes ([6.5](#65-recurring-items)).
- **Free-text units.** "pc" and "pcs" are different units, so deduplication does not merge them.
- **No offline mode.** Both clients need a connection; an edit made without one fails with an error and is not queued.
- **No notifications** on any platform.
- **No undo** for deletions or for completing a recurring item.
- **No account deletion and no list ownership transfer.** The foreign-key rules in [5.3](#53-constraints-indexes-and-referential-actions) already define what happens when they are added.
- **iOS target** is built only on macOS and is not tested on a physical iPhone.
- **No desktop app**; the web client covers desktop browsers.

**Recommended schema migrations** (compatible with MariaDB 10.4; `CHECK` constraints fail if existing rows violate them, so fix the data first):

```sql
-- 1. Enforce in the database what PHP already validates
ALTER TABLE items
  ADD CONSTRAINT chk_items_quantity CHECK (quantity > 0),
  ADD CONSTRAINT chk_items_recurring CHECK (
    (is_recurring = 0 AND recurring_frequency IS NULL)
    OR (is_recurring = 1 AND due_date IS NOT NULL
        AND recurring_frequency IN ('Daily', 'Weekly', 'Monthly')));

-- 2. Composite indexes for deduplication, My Items and Calendar
ALTER TABLE items
  ADD KEY idx_items_dedup (list_id, status, name, unit),
  ADD KEY idx_items_my (assigned_to_user_id, status, due_date),
  ADD KEY idx_items_calendar (list_id, due_date);

-- 3. No duplicate custom category names per user
ALTER TABLE categories
  ADD UNIQUE KEY uq_categories_user_name (user_id, name);

-- 4. Record who completed an item and when
ALTER TABLE items
  ADD COLUMN completed_at DATETIME NULL AFTER status,
  ADD COLUMN completed_by_user_id INT UNSIGNED NULL AFTER completed_at,
  ADD CONSTRAINT fk_items_completed_by FOREIGN KEY (completed_by_user_id)
    REFERENCES users (id) ON DELETE SET NULL;
```

**Planned for v2**

- **Optimistic locking:** a `revision` column on items; every update sends the revision it is based on and the server returns `409 Conflict` with the current version if another user saved first; the client offers *Keep server version* or *Overwrite*.
- **Incremental sync:** a `revision` counter on lists plus a change feed (`GET items.php?list_id={id}&since={revision}`) that returns only changed items and the IDs of deleted ones, which requires soft deletes (`deleted_at`).
- **Race-free deduplication:** perform the candidate lookup and the insert or update in one transaction that locks the list row (`SELECT … FOR UPDATE`).
- **Accounts:** email verification before invitations can be accepted, password reset by email, login rate limiting.
- **Recurrence:** a recurrence anchor and a per-item time zone, so monthly items keep their day of month and local times survive daylight-saving changes.
- **Units:** a fixed list of units (`ENUM` or lookup table) instead of free text.
- **Notifications:** reminders for items that are due soon or overdue (Android first).
