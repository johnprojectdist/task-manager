# 🧠 Task Manager

A robust web-based task management platform built with the LAMP stack (Linux, Apache, MySQL, PHP), designed to simplify task organization, foster collaboration, and enhance productivity for teams of all sizes.

https://github.com/user-attachments/assets/8ea7ac5f-be17-4f00-b1af-2ad4ae64069e



## 🚀 Features

### 🔐 User & Authentication
- Secure user registration and login
- Session management
- Role-based access control (Admin / Member)

### 👥 Team & Workspace Management
- Create and manage teams
- Invite members to workspaces
- Define and manage team-level permissions

### 📁 Project Management
- Create and edit projects with descriptions and timelines
- Password-protected project access
- Assign members to specific projects

### ✅ Task Management
- Full CRUD (Create, Read, Update, Delete) operations for tasks
- Task assignment and status tracking
- Set due dates and mark tasks as completed

### 📊 Performance Evaluation
- Track task completion rates and timeliness
- Collect feedback scores
- Automatically calculate Task Performance Score (TPS)

### 🔔 Notifications
- In-app alerts for task updates
- Email notifications for assignments and approaching deadlines

### 📈 Reporting & Dashboard
- Visual dashboards to display task status and productivity
- Chart.js integration for data visualization

### 📎 File Management (Future Scope)
- Upload and attach files to tasks
- Secure file storage and downloads

---

## 🧱 Project Structure
<pre>
  task-manager/
├── assets/
│ ├── css/ # Styling
│ │ ├── style.css
│ │ └── auth.css
│ ├── js/ # Scripts
│ │ ├── main.js
│ │ ├── auth.js
│ │ ├── tasks.js
│ │ └── charts.js
│ └── images/ # Icons & images
├── config/
│ └── db.php # DB connection setup
├── includes/
│ ├── header.php
│ ├── footer.php
│ └── functions.php # Reusable PHP functions
├── modules/
│ ├── auth/ # Login, register, logout
│ ├── dashboard/ # Dashboard UI
│ ├── projects/ # Project management
│ ├── tasks/ # Task CRUD
│ ├── teams/ # Team workspace
│ └── reports/ # Performance reports
├── uploads/ # For future file uploads
└── index.php # App entry point
</pre>


---

## 🛠️ Tech Stack

- **Frontend**: HTML, CSS, JavaScript, Bootstrap
- **Backend**: PHP
- **Database**: MySQL

---

## 📌 Future Enhancements

- Real-time collaboration using WebSockets
- External calendar integrations (Google Calendar, Outlook)
- Full-fledged file/document management
- Role-based advanced permissions (custom roles)
- Enhanced analytics and productivity insights

---

## 👨‍💻 Team Members

- Devdath S Nair  
- John Sijo Karakunnel  
- Allan Sherin  
- Sanrose Thomas  

---

## 📝 License

This project is for academic and personal learning purposes.

---

## 📎 Getting Started

1. Clone the repository  
   ```bash
   git clone https://github.com/your-username/task-manager.git

