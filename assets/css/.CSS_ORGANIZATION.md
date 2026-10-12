# CSS Organization - PortalSite

## Overview

CSS is modular and organized by responsibility: a global base layer, a shared admin layout, and page-specific styles. Recent updates focused on responsive behavior, mobile navigation, and global utilities.

## What changed recently (Oct 30, 2025)

- Global responsive utilities in `base.css` (responsive images, text sizing, mobile touch targets, horizontal scroll prevention)
- Standardized `.maintenance-image` sizing (400px → 300px → 250px at smaller breakpoints)
- Comprehensive responsive layout in `admin-layout.css` with a mobile sidebar pattern
- Added mobile menu UI classes in CSS (overlay/button) to work with `assets/js/mobile-menu.js`
- Tuned header height via CSS variable `--admin-header-h` across breakpoints

## CSS File Structure

### 📁 assets/css/

#### 1. `base.css` (Global/Shared Styles)

- Reset (\*, margin, padding, box-sizing)
- Base typography and layout primitives
- Utility classes: `.error-message`, `.error`, `.success`, `.message`
- Shared components: `.logo`, `.back-btn`
- Shared form styles: `.form-group`, inputs, selects, focus states
- Maintenance asset: `.maintenance-image` with responsive max-widths
- Responsive utilities:
  - Images are fluid by default (`img { max-width: 100%; height: auto; }`)
  - Responsive text sizing at 768px and 480px
  - Prevent horizontal scroll on mobile (`html, body { overflow-x: hidden; }`)
  - Touch-friendly min targets on coarse pointers (44px)
- Used by: ALL pages

#### 2. `login.css` (Login Page)

- Login container, form layout, gradient background, responsive tweaks
- Used by: `auth/login.php`

#### 3. `forgot-password.css` (Forgot Password Page)

- Container, form, link, and success message styles
- Used by: `auth/forgot_password.php`

#### 4. `admin-layout.css` (Admin Page Layout)

- Global admin shell: `body.admin-page`, `.admin-container`, `.admin-layout`
- Header: `.welcome-section`, `.welcome-left`, `.welcome-logo`, uses `--admin-header-h`
- Sidebar: `.side-nav`, `.nav-btn`, `.adminnav`, `.logout-btn`, groups + dropdowns
- Content: `.content-area`, `.main-content`
- Mobile navigation (CSS hooks for JS):
  - `.side-nav.mobile-open` for slide-in
  - `.mobile-menu-overlay` backdrop
  - `.mobile-menu-btn` hamburger and active state bars
- Responsive breakpoints:
  - ≤1024px: smaller header/logo, tighter padding
  - ≤768px: stacked header, compact sidebar, adjusted content margins
  - ≤600px: hidden sidebar by default, slide-in drawer, overlay + hamburger
  - ≤380px: minimal typography/padding
- Used by: ALL admin pages (dashboard, user_list, register_new, remove_user, edit_user)

#### 5. `dashboard.css` (Dashboard Tiles)

- Flex-wrap tile grid with gaps
- `.tile` card/button styles with hover transitions
- Responsive grid:
  - Desktop: 3 columns
  - ≤1024px: 2 columns
  - ≤600px: single column
- Used by: `pages/dashboard.php`

#### 6. `user-list.css` (User List Page)

- Table, actions, search, column utilities
- Password reset popup components, toggles
- Used by: `admin/user_list.php`

#### 7. `register-user.css` (Register New User)

- Register form container and controls
- Hints, validation, and button styles
- Used by: `admin/register_new.php`

#### 8. `remove-user.css` (Remove User Page)

- Remove flow container, warning styles, destructive action button
- Used by: `admin/remove_user.php`

#### 9. `edit-user.css` (Edit User Page)

- Edit form container, disabled inputs, info boxes, submit button
- Used by: `admin/edit_user.php`

#### 10. `stylesheet.css` (Legacy)

- Kept for backward compatibility; new work should use modular files above

## Page to CSS Mapping

| Page                             | CSS Files Required                            |
| -------------------------------- | --------------------------------------------- |
| `auth/login.php`                 | base.css, login.css                           |
| `auth/forgot_password.php`       | base.css, forgot-password.css                 |
| `auth/logout.php`                | base.css (plus inline page styles)            |
| `pages/_template.php`            | base.css, admin-layout.css, dashboard.css     |
| `pages/dashboard.php`            | base.css, admin-layout.css, dashboard.css     |
| `pages/bid_tracking/index.php`         | base.css, admin-layout.css, dashboard.css     |
| `pages/equipments.php`           | base.css, admin-layout.css, dashboard.css     |
| `pages/scheduling.php`           | base.css, admin-layout.css, dashboard.css     |
| `pages/engineering.php`          | base.css, admin-layout.css, dashboard.css     |
| `pages/employee_information.php` | base.css, admin-layout.css, dashboard.css     |
| `pages/for_sale.php`             | base.css, admin-layout.css, dashboard.css     |
| `pages/project_checklist.php`    | base.css, admin-layout.css, dashboard.css     |
| `pages/pictures.php`             | base.css, admin-layout.css, dashboard.css     |
| `pages/forms.php`                | base.css, admin-layout.css, dashboard.css     |
| `pages/manuals.php`              | base.css, admin-layout.css, dashboard.css     |
| `pages/videos.php`               | base.css, admin-layout.css, dashboard.css     |
| `pages/maps.php`                 | base.css, admin-layout.css, dashboard.css     |
| `admin/user_list.php`            | base.css, admin-layout.css, user-list.css     |
| `admin/register_new.php`         | base.css, admin-layout.css, register-user.css |
| `admin/remove_user.php`          | base.css, admin-layout.css, remove-user.css   |
| `admin/edit_user.php`            | base.css, admin-layout.css, edit-user.css     |

## Breakpoints (summary)

- Desktop: >1024px
- Tablet: ≤1024px
- Mobile landscape/tablet portrait: ≤768px
- Mobile portrait: ≤600px (mobile menu enabled)
- Very small mobile: ≤380px

## JS interplay

- `assets/js/mobile-menu.js` wires up the hamburger and overlay behavior for classes defined in `admin-layout.css`.
