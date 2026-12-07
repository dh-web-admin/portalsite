<?php require_once __DIR__ . '/auth_check.php'; ?>
<?php require_once __DIR__ . '/../../partials/url.php'; ?>
<?php $subTitle = 'Getting Started'; ?>
<!DOCTYPE html>
<html lang="en">
	<head>
		<meta charset="UTF-8" />
		<meta name="viewport" content="width=device-width, initial-scale=1.0" />
		<title>Getting Started</title>
		<link rel="stylesheet" href="../styles/getting-started.css?v=<?php echo filemtime(__DIR__ . '/../styles/getting-started.css'); ?>" />
	</head>
	<body>
		<div class="layout-shell">
			<div class="top-bar">
				<div class="top-bar-left">
					<button class="btn-back" onclick="location.href='index.php'" title="Back to developer dashboard">← Back</button>
					<div class="top-bar-title">
					<h3>Developer Dashboard</h3>
					<?php if (!empty($subTitle)): ?>
						 <span class="top-subtitle"><?php echo htmlspecialchars($subTitle); ?></span>
					<?php endif; ?>
					</div>
				</div>
				<div class="actions">
					<a class="secondary" href="<?php echo htmlspecialchars(base_url('/pages/dashboard/view.php')); ?>">Employee Portal</a>
					<a id="logoutLink" href="<?php echo htmlspecialchars(base_url('/auth/logout/view.php')); ?>">Logout</a>
				</div>
			</div>
			<?php if (!empty($_SESSION['flash'] ?? '')): ?>
				<div class="flash"><?php echo htmlspecialchars($_SESSION['flash']); unset($_SESSION['flash']); ?></div>
			<?php endif; ?>
        
			<main class="main-content">
				<section class="card">
					<h3>Pre-req — download necessary software and languages</h3>
					<ul class="checklist">
						<li><span class="check-icon" aria-hidden="true"></span><div><strong>XAMPP</strong><div class="sub-items">Install XAMPP (Apache, MySQL) and ensure services run. <br> <a href="https://www.apachefriends.org/download.html" target="_blank" rel="noopener noreferrer">Click to download XAMPP</a></div></div></li>
						<li><span class="check-icon" aria-hidden="true"></span><div><strong>Code editor</strong><div class="sub-items">Recommended: VS Code </div></div></li>
					<li><span class="check-icon" aria-hidden="true"></span><div><strong>Github and its Tools</strong><div class="sub-items">Recommended: Install and login to Github Desktop and Github Credential Manager  </div></div></li>
					</ul>
				</section>
					<section class="card card-spaced">
						<h3>Code and Production Access</h3>
						<p class="muted">Request repository access.</p>
						<form class="access-form" id="githubAccessForm" method="post" action="<?php echo htmlspecialchars(base_url('/dev/api/request_github_access.php')); ?>">
							<label class="field-label" for="github_username">GitHub username</label>
							<input class="github-input" id="github_username" name="github_username" type="text" placeholder="your-github-username"> 
							<div class="railway-section">
								<strong class="railway-title">Railway access</strong>
								<p class="muted railway-note">DH uses Railway to deploy our projects online. If you don't have a Railway account already, go to <a href="https://railway.app" target="_blank" rel="noopener noreferrer">railway.com</a> and create an account. Once you've done that enter your email address below:</p>
								<input class="railway-input" id="railway_email" name="railway_email" type="email" placeholder="your@email.com">
							</div>
							<div class="submit-row">
								<button class="submit-btn" type="submit">Submit Request</button>
							</div>
						</form>
					</section>
					<section class="card card-spaced">
							<h3>Setting up project folder</h3>
							<p class="muted">Steps to create and prepare your local project folder</p>
							<ol class="steps">
								<li><div>Open File Explorer and navigate to the directory where you installed XAMPP. Then go to <code>htdocs</code> and create a new folder named <strong>PortalSite</strong>.</div></li>
								<li><div>Open GitHub Desktop and click <em>Clone a repository on your local drive</em>, then select <strong>dh-web-admin/portalsite</strong>.</div></li>
								<li><div>Set the local path to the <strong>PortalSite</strong> folder. Eg: <code>C:\xampp\htdocs\PortalSite</code></div></li>
								<li><div>Click <em>Clone</em>.</div></li>
							</ol>
							<div class="note"><div>You can also clone from the command line: <a href="https://github.com/dh-web-admin/portalsite" target="_blank" rel="noopener noreferrer">https://github.com/dh-web-admin/portalsite</a></div></div>
						</section>
						<section class="card card-spaced">
							<h3>Task Queue</h3>
							<p class="muted">Overview of background tasks and the current processing queue for development. Use this to inspect pending jobs and retry or cancel tasks while testing integrations.</p>
							<ul class="queue-list">
								<li>View pending tasks and their payloads</li>
								<li>Retry or cancel individual jobs</li>
								<li>Filter by task type (emails, imports, exports)</li>
							</ul>
							<div class="queue-link-row">
								<a class="actions queue-link" href="task_queue.php"><span class="secondary">Open Task Queue</span></a>
							</div>
						</section>

			</main>

			<footer>
				<p>Developer Documentation • Internal Use Only</p>
				<p>• Maintained by Samip Kafle</p>
			</footer>
		</div>

		<script src="../scripts/getting-started.js?v=<?php echo filemtime(__DIR__ . '/../scripts/getting-started.js'); ?>"></script>
	</body>
</html>

