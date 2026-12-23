# JobMatch AI – Intelligent Job Recruitment & Matching Platform

### Connecting Talent with Opportunities Through Intelligent Job Matching

JobMatch AI is a web-based recruitment platform designed to simplify the hiring process by connecting job seekers with employers. The platform enables companies to publish job vacancies, manage applications, and communicate recruitment decisions, while job seekers can upload their CVs, discover relevant opportunities, and track their applications.

The system incorporates automated CV analysis and keyword-based job matching to recommend employment opportunities based on candidates' skills, qualifications, and professional experience.

## Key Features

### Job Seekers
- Secure account registration and authentication.
- Personal profile management.
- Upload and manage CVs.
- Automated CV text extraction and keyword analysis.
- Intelligent job recommendations based on CV content.
- Search and filter available job opportunities.
- Apply for advertised vacancies.
- Track application progress and recruitment decisions.
- Receive notifications and employer feedback.
- Save interesting job opportunities.

### Companies & Employers
- Company registration and profile management.
- Publish, edit, and manage job vacancies.
- Specify job requirements, qualifications, skills, and experience.
- View and manage submitted applications.
- Access and download candidate CVs.
- Shortlist and evaluate applicants.
- Schedule interviews.
- Update application statuses.
- Provide recruitment feedback to candidates.

### System Administrator
- Centralized administrative dashboard.
- Manage registered job seekers and companies.
- Verify company registrations.
- Monitor and manage job postings.
- Manage user accounts and access permissions.
- Monitor applications and platform activities.
- Manage job categories and system settings.
- Oversee platform maintenance and security.

## Technology Stack

| Technology | Purpose |
|---|---|
| Backend | PHP 8.2+ (no framework — modular, procedural) |
| Database | MySQL 8 / MariaDB 10.5+ (InnoDB, utf8mb4) |
| Data access | PDO with prepared statements everywhere |
| Frontend | HTML5, vanilla JavaScript |
| Styling | **Custom inbuilt CSS framework** (`assets/css/style.css`) — no Bootstrap, no Tailwind no CDN |
| Icons | Inline SVG + Unicode glyphs — no Font Awesome |
| Server | Apache (via XAMPP for local dev) |
| Email | PHPMailer (optional — falls back to `email_log` logging when disabled) |

**Zero external runtime dependencies.** Everything loads from `localhost` — you can run this completely offline.

## System Architecture

The platform consists of three main user modules:

1. **Job Seeker Module** – CV management, job discovery, applications, and tracking.
2. **Employer Module** – Company management, job publishing, candidate evaluation, and recruitment.
3. **Administrator Module** – Platform administration, user management, verification, and system monitoring.


## Job Matching Engine

JobMatch AI analyses uploaded CV documents to identify relevant professional information, including:

- Technical and professional skills.
- Educational qualifications.
- Work experience.
- Professional certifications.
- Industry-related keywords.

The extracted information is compared against available job descriptions and requirements to generate relevant job recommendations and compatibility scores.

The matching engine is designed to assist candidates in discovering suitable opportunities and does not independently make recruitment decisions.

## Security

The platform incorporates security measures including:

Passwords — password_hash() (bcrypt) + password_verify() + password_needs_rehash()

SQL injection — 100% PDO prepared statements, emulated prepares disabled

XSS — every output escaped through e() (htmlspecialchars)

CSRF — token on every POST form and AJAX call

Session hardening — regenerate ID on login, HttpOnly + SameSite=Lax + Secure (HTTPS) cookies, 30-minute idle timeout

Role-based access control — require_role('seeker'|'company'|'admin') guards every role-area page

Cross-tenant isolation — every company query is scoped by company_id; a company can never see another company's jobs, applications, or CVs

File upload safety — MIME + extension validation, UUID filenames, stored outside the webroot (uploads_private/), served only through ownership-checked PHP download proxies

Rate limiting — login (10 attempts / 5 min) and contact form (3 / hour)

Password reset — tokens stored as SHA-256 hashes, single-use, 1-hour expiry, cleaned up on login

Admin activity audit log — every admin action is written to admin_activity_logs

Security headers — X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy

Blocked paths — .htaccess returns 403 for config/, includes/, tools/, *.sql, *.md, uploads_private/

## Project Status

**Development:** Ongoing

The platform is being developed incrementally, with continuous improvements to its functionality, security, user experience, and recruitment automation capabilities.

## Future Enhancements

- Advanced AI-powered CV analysis.
- Semantic job and candidate matching.
- Email and real-time notifications.
- Advanced recruitment analytics.
- Interview scheduling and management.
- Improved reporting and administrative tools.

## Author

**Mathew Nuru**

Software Developer | Cybersecurity Enthusiast | Web Developer

GitHub: https://github.com/Nur123M

## License

This project is developed for educational and professional development purposes.