# PortalSite - Employee Portal & User Management System

A comprehensive web-based employee portal built with PHP and MySQL, featuring role-based access control and complete user management functionality.

## 🚀 Features

- **User Authentication**: Secure login system with password hashing
- **Role-Based Access Control**: Multiple user roles (Admin, Project Manager, Estimator, etc.)
- **User Management**:
  - Add new users
  - Edit user details
  - Remove users
  - Reset user passwords
  - Search and filter users
- **Admin Dashboard**: Intuitive tile-based navigation
- **Responsive Design**: Modern CSS with gradients and animations
- **Security**: Prepared statements, password validation, session management

## 🛠️ Technologies Used

- **Backend**: PHP 8.x
- **Database**: MySQL 5.7+
- **Frontend**: HTML5, CSS3, JavaScript
- **Server**: Apache (XAMPP)

## 📋 Requirements

- PHP 8.0 or higher
- MySQL 5.7 or higher
- Apache web server
- Modern web browser

## 🔧 Installation

### 1. Clone the repository

```bash
git clone https://github.com/dh-web-admin/portalsite.git
cd portalsite
```

### 2. Set up the database

```sql
CREATE DATABASE dhdatabase;
USE dhdatabase;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Create default admin user (password: Admin123!)
INSERT INTO users (name, email, password, role)
VALUES ('Admin', 'admin@example.com', '$2y$10$example_hash_here', 'admin');
```

### 3. Configure database connection

`config/config.php` is already in the repo and needs no changes: it uses the XAMPP
defaults (`root`, no password, database `dhdatabase`) locally and the `DB_*`
environment variables on Railway.

### 4. Set up web server

**XAMPP**

```bash
# Place project in: C:\xampp\htdocs\PortalSite\
# Access via: http://localhost/PortalSite/
```

## 📁 Project Structure

```
PortalSite/
├── admin/                   # Admin-only pages, one folder per page
│   ├── user_list/           #   view.php + index.php + style.css + script.js
│   ├── register_new/ · backup/
│   ├── permissions/          #   role_permissions.php + employee_permissions.php
│   └── api/                 # Admin-only AJAX endpoints
├── auth/                    # Authentication, one folder per page
│   ├── login/ · logout/ · request_reset/
│   └── login_register.php · create_sso.php · reauth.php  # handlers, no view
├── pages/                   # Every other page, one folder per page
│   └── <key>/view.php (or index.php) + style.css + script.js + api/
├── api/                     # Endpoints used by more than one page
│   └── _shared/
├── src/                     # Shared PHP: bootstrap.php, db.php, page.php,
│                             #   mail.php, auth.php, access_gate.php,
│                             #   permissions.php, account_lock.php, reauth.php,
│                             #   upload_guard.php, url.php
├── layouts/                 # The shared page shell (portal.php, blank.php,
│                             #   parts/) that every page renders through
├── config/                  # Configuration
│   ├── config.php           # Database connection (local + Railway)
│   └── pages.php            # Page manifest: key, label, icon, default roles
├── assets/                  # Truly global static files only
│   ├── css/ · js/ · images/
├── dev/                     # Developer dashboard
│   └── php/ (pages) · api/ · scripts/ · styles/ · assets/
├── docs/                    # Project documentation
└── index.php                # Front controller / entry point
```

## 🔐 Security Features

- ✅ Password hashing with `password_hash()`
- ✅ Prepared statements (SQL injection protection)
- ✅ Session-based authentication
- ✅ Role-based access control
- ✅ Password strength validation
- ✅ XSS protection with `htmlspecialchars()`

### Password Requirements

- Minimum 8 characters
- At least 1 number
- At least 1 uppercase letter
- At least 1 special character

## 👥 User Roles

- **Admin**: Full system access
- **Project Manager**: (Future implementation)
- **Estimator**: (Future implementation)
- **Accounting**: (Future implementation)
- **Superintendent**: (Future implementation)
- **Foreman**: (Future implementation)
- **Mechanic**: (Future implementation)
- **Operator**: (Future implementation)
- **Laborer**: (Future implementation)

## 🎨 CSS Organization

The project uses modular CSS files for better maintainability:

- `base.css` - Global styles and utilities
- `admin-layout.css` - Admin page layout
- `dashboard.css` - Dashboard tiles
- `user-list.css` - User list table and modals

Every page's own styles live in the `style.css` inside its folder.

## 📖 Documentation

- [Daily Workflow Guide](docs/daily-workflow.md)
- [Railway Deployment Guide](docs/railway-deployment.md)

## ⚠️ Important Notes

- Never put passwords in `config/config.php`: it is committed. Use environment variables instead
- Always use environment-specific configuration
- Keep your database credentials secure
- Regularly backup your database

---

**Last Updated**: October 24, 2025
**Version**: 1.0.0
