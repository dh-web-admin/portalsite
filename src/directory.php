<?php
/**
 * The shared contact directory: one record per person and per company, used by
 * every page that asks for a person or a company.
 *
 *   directory_companies       one row per company
 *   directory_contacts        one row per person (full name), optionally at a company
 *   directory_contact_roles   what a person is: General Contractor, Parts Supplier, ...
 *   directory_company_roles   the same for a company
 *   directory_links           which page row points at which contact/company
 *                             (source + source_id, e.g. 'bid_gc' + general_contractor.id)
 *
 * Pages keep their own rows (a GC on a bid, a supplier on the map, ...). After a
 * page saves one, it calls directory_after_save(); after a delete,
 * directory_after_delete(). Both are safe to call anywhere: they never throw,
 * so a directory problem can never break the page's own save.
 *
 * Matching a person, in order:
 *   1. the same email, when the names agree (or one side has no name)
 *   2. the same name at the same company
 *   3. the same name, when only one person has it and one side has no company
 *   4. otherwise a new person
 * Before those: a page row whose name has not changed stays with the person it
 * is linked to, and a person picked from the directory on the page (the shared
 * contact field, assets/js/contact-field.js) is used when the name agrees.
 * Names alone never merge two people at different companies. Details found on a
 * page only fill empty fields; they never overwrite what the directory holds.
 */

const DIRECTORY_SCHEMA_VERSION = 1;

/**
 * Every page table that holds a person or a company. 'sql' selects the row with
 * fixed aliases: source_id, name, company, email, phone, company_phone,
 * company_email, company_address, union_status, role, project_number, label.
 * 'sticky' sources are the person themselves (an edit there is an edit of the
 * person); the rest are mentions of a person, re-matched when they change.
 */
function directory_sources(): array
{
    return [
        'client' => [
            'table' => 'clients', 'pk' => 'client_id', 'sticky' => true,
            'sql' => "SELECT client_id AS source_id, client_name AS name, current_employer AS company,
                        client_email AS email, contact_phone AS phone, client_address AS address, city, state,
                        website, notes, family_details, previous_employment, client_number,
                        union_status, client_type AS role, NULL AS project_number, NULL AS label
                      FROM clients",
        ],
        'bid_gc' => [
            'table' => 'general_contractor', 'pk' => 'id', 'role' => 'General Contractor',
            'sql' => "SELECT id AS source_id, general_contractor_name AS name, general_contractor AS company,
                        general_contractor_email AS email, general_contractor_number AS phone,
                        general_contractor_address AS company_address,
                        CASE WHEN is_union = 1 THEN 'Union' END AS union_status,
                        TRIM(dhss_project_number) AS project_number, NULL AS label
                      FROM general_contractor",
        ],
        'supplier' => [
            'table' => 'suppliers', 'pk' => 'id', 'role' => 'Supplier',
            'sql' => "SELECT id AS source_id, sales_contact AS name, name AS company, email,
                        contact_number AS phone, location_phone AS company_phone,
                        service AS role, NULL AS project_number, location_name AS label
                      FROM suppliers",
        ],
        // The parts catalog (pages/equipments/catalog_lib.php): each part's supplier.
        'part' => [
            'table' => 'eq_items', 'pk' => 'item_id', 'role' => 'Parts Supplier',
            'sql' => "SELECT * FROM (SELECT item_id, item_id AS source_id, supplier_contact AS name, supplier AS company,
                        supplier_email AS email, supplier_phone AS phone, supplier_address AS company_address,
                        NULL AS project_number, name AS label
                      FROM eq_items WHERE kind = 'part') part_items",
        ],
        'schedule_owner' => [
            'table' => 'scheduled_projects', 'pk' => 'project_id', 'role' => 'Owner',
            'sql' => "SELECT project_id AS source_id, owner_contact_name AS name, owner_name AS company,
                        owner_email AS email, owner_phone AS phone, owner_address AS company_address,
                        NULL AS project_number, project_name AS label
                      FROM scheduled_projects",
        ],
        'schedule_contractor' => [
            'table' => 'scheduled_projects', 'pk' => 'project_id', 'role' => 'General Contractor',
            'sql' => "SELECT project_id AS source_id, contractor_contact_name AS name, contractor_name AS company,
                        contractor_email AS email, contractor_phone AS phone, contractor_address AS company_address,
                        NULL AS project_number, project_name AS label
                      FROM scheduled_projects",
        ],
    ];
}

// ---------------------------------------------------------------- keys

/** "  Mike  O'Brien " -> "mike o brien": how two names are compared. */
function directory_name_key(?string $s): string
{
    $s = mb_strtolower(trim((string)$s), 'UTF-8');
    $s = str_replace('&', ' and ', $s);
    $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}

/** Company names also ignore a trailing Inc, LLC, Co, Corp...: "Messer Construction Co." = "Messer Construction". */
function directory_company_key(?string $s): string
{
    $k = directory_name_key($s);
    $k = preg_replace('/^the /', '', $k);
    do {
        $before = $k;
        $k = preg_replace('/ (inc|incorporated|llc|l l c|ltd|limited|co|corp|corporation|company)$/', '', $k);
    } while ($k !== $before);
    return $k;
}

function directory_email_key(?string $s): ?string
{
    $s = mb_strtolower(trim((string)$s), 'UTF-8');
    return ($s !== '' && strpos($s, '@') !== false) ? $s : null;
}

function directory_clean($v): ?string
{
    $v = trim((string)$v);
    return $v === '' ? null : $v;
}

// ---------------------------------------------------------------- db helpers

function directory_q(mysqli $conn, string $sql, array $params = []): mysqli_stmt
{
    $st = $conn->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) $types .= is_int($p) ? 'i' : 's';
        $st->bind_param($types, ...$params);
    }
    $st->execute();
    return $st;
}

function directory_rows(mysqli $conn, string $sql, array $params = []): array
{
    $st = directory_q($conn, $sql, $params);
    $res = $st->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $st->close();
    return $rows;
}

function directory_row(mysqli $conn, string $sql, array $params = []): ?array
{
    $rows = directory_rows($conn, $sql, $params);
    return $rows[0] ?? null;
}

// ---------------------------------------------------------------- schema

/**
 * Creates the tables and fills them from every page table, once. Returns false
 * when another request is doing that right now (callers then skip this time).
 */
function directory_ensure(mysqli $conn): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;

    $have = $conn->query("SHOW TABLES LIKE 'directory_meta'");
    if ($have && $have->num_rows > 0) {
        $v = $conn->query("SELECT v FROM directory_meta WHERE k = 'schema_version'");
        $row = $v ? $v->fetch_row() : null;
        if ($row && (int)$row[0] >= DIRECTORY_SCHEMA_VERSION) return $ready = true;
    }

    $lock = $conn->query("SELECT GET_LOCK('portal_directory_migrate', 0)")->fetch_row();
    if (!$lock || (int)$lock[0] !== 1) return $ready = false;
    try {
        // Another request may have finished while we waited for the lock.
        $have = $conn->query("SHOW TABLES LIKE 'directory_meta'");
        if ($have && $have->num_rows > 0) {
            $row = $conn->query("SELECT v FROM directory_meta WHERE k = 'schema_version'")->fetch_row();
            if ($row && (int)$row[0] >= DIRECTORY_SCHEMA_VERSION) return $ready = true;
        }
        directory_create_tables($conn);
        @set_time_limit(300);
        directory_backfill($conn);
        directory_q($conn, "INSERT INTO directory_meta (k, v) VALUES ('schema_version', ?), ('backfilled_at', NOW())
                            ON DUPLICATE KEY UPDATE v = VALUES(v)", [(string)DIRECTORY_SCHEMA_VERSION])->close();
        return $ready = true;
    } catch (Throwable $e) {
        error_log('directory_ensure: ' . $e->getMessage());
        return $ready = false;
    } finally {
        $conn->query("SELECT RELEASE_LOCK('portal_directory_migrate')");
    }
}

function directory_create_tables(mysqli $conn): void
{
    $opts = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $conn->query("CREATE TABLE IF NOT EXISTS directory_meta (
        k VARCHAR(60) NOT NULL PRIMARY KEY,
        v VARCHAR(255) NULL
    ) $opts");
    $conn->query("CREATE TABLE IF NOT EXISTS directory_companies (
        company_id   INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name         VARCHAR(255) NOT NULL,
        name_key     VARCHAR(255) NOT NULL,
        phone        VARCHAR(60)  NULL,
        email        VARCHAR(255) NULL,
        website      VARCHAR(255) NULL,
        address      VARCHAR(255) NULL,
        city         VARCHAR(100) NULL,
        state        VARCHAR(60)  NULL,
        union_status VARCHAR(20)  NULL,
        notes        TEXT NULL,
        created_by   VARCHAR(255) NULL,
        created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_directory_company_key (name_key)
    ) $opts");
    $conn->query("CREATE TABLE IF NOT EXISTS directory_contacts (
        contact_id          INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        full_name           VARCHAR(255) NOT NULL,
        name_key            VARCHAR(255) NOT NULL,
        company_id          INT NULL,
        job_title           VARCHAR(120) NULL,
        email               VARCHAR(255) NULL,
        email_key           VARCHAR(255) NULL,
        phone               VARCHAR(60)  NULL,
        mobile              VARCHAR(60)  NULL,
        address             VARCHAR(255) NULL,
        city                VARCHAR(100) NULL,
        state               VARCHAR(60)  NULL,
        website             VARCHAR(255) NULL,
        union_status        VARCHAR(20)  NULL,
        client_number       VARCHAR(50)  NULL,
        notes               TEXT NULL,
        family_details      TEXT NULL,
        previous_employment TEXT NULL,
        created_by          VARCHAR(255) NULL,
        created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY ix_directory_contact_name (name_key),
        KEY ix_directory_contact_email (email_key),
        KEY ix_directory_contact_company (company_id),
        CONSTRAINT fk_directory_contact_company FOREIGN KEY (company_id)
            REFERENCES directory_companies (company_id) ON DELETE SET NULL
    ) $opts");
    $conn->query("CREATE TABLE IF NOT EXISTS directory_contact_roles (
        contact_id INT NOT NULL,
        role       VARCHAR(120) NOT NULL,
        PRIMARY KEY (contact_id, role),
        KEY ix_directory_contact_role (role),
        CONSTRAINT fk_directory_contact_role FOREIGN KEY (contact_id)
            REFERENCES directory_contacts (contact_id) ON DELETE CASCADE
    ) $opts");
    $conn->query("CREATE TABLE IF NOT EXISTS directory_company_roles (
        company_id INT NOT NULL,
        role       VARCHAR(120) NOT NULL,
        PRIMARY KEY (company_id, role),
        KEY ix_directory_company_role (role),
        CONSTRAINT fk_directory_company_role FOREIGN KEY (company_id)
            REFERENCES directory_companies (company_id) ON DELETE CASCADE
    ) $opts");
    $conn->query("CREATE TABLE IF NOT EXISTS directory_links (
        link_id        INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        source         VARCHAR(40)  NOT NULL,
        source_id      INT NOT NULL,
        contact_id     INT NULL,
        company_id     INT NULL,
        role           VARCHAR(120) NULL,
        project_number VARCHAR(100) NULL,
        label          VARCHAR(255) NULL,
        updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_directory_link_source (source, source_id),
        KEY ix_directory_link_contact (contact_id),
        KEY ix_directory_link_company (company_id),
        KEY ix_directory_link_project (project_number),
        CONSTRAINT fk_directory_link_contact FOREIGN KEY (contact_id)
            REFERENCES directory_contacts (contact_id) ON DELETE SET NULL,
        CONSTRAINT fk_directory_link_company FOREIGN KEY (company_id)
            REFERENCES directory_companies (company_id) ON DELETE SET NULL
    ) $opts");
}

// ---------------------------------------------------------------- resolve

const DIRECTORY_CONTACT_FIELDS = ['email', 'phone', 'mobile', 'job_title', 'address', 'city', 'state', 'website',
    'union_status', 'client_number', 'notes', 'family_details', 'previous_employment'];
const DIRECTORY_COMPANY_FIELDS = ['phone', 'email', 'website', 'address', 'city', 'state', 'union_status', 'notes'];

/**
 * Cleans one row of input the same way for a single save and for the bulk
 * fill: who the person is, which company, and which details go where.
 */
function directory_prepare(array $in): array
{
    $name = directory_clean($in['name'] ?? null);
    $company = directory_clean($in['company'] ?? null);
    // A company typed into the person field: it is the company, not a person.
    if ($name !== null && $company !== null && directory_company_key($name) === directory_company_key($company)) $name = null;
    if ($name !== null && directory_name_key($name) === '') $name = null;
    if ($company !== null && directory_company_key($company) === '') $company = null;

    $person = $name !== null; // contact details belong to the person when there is one
    $companyVals = [
        'phone'   => $in['company_phone'] ?? ($person ? null : ($in['phone'] ?? null)),
        'email'   => $in['company_email'] ?? ($person ? null : ($in['email'] ?? null)),
        'website' => $in['company_website'] ?? ($person ? null : ($in['website'] ?? null)),
        'address' => $in['company_address'] ?? ($person ? null : ($in['address'] ?? null)),
        'city'    => $in['company_city'] ?? ($person ? null : ($in['city'] ?? null)),
        'state'   => $in['company_state'] ?? ($person ? null : ($in['state'] ?? null)),
        'union_status' => $in['union_status'] ?? null,
        'notes'   => $person ? null : ($in['notes'] ?? null),
    ];
    $contactVals = [];
    foreach (DIRECTORY_CONTACT_FIELDS as $f) $contactVals[$f] = $in[$f] ?? null;
    $clean = fn($a) => array_filter(array_map('directory_clean', $a), fn($v) => $v !== null);
    return [
        'name' => $name,
        'name_key' => $name !== null ? directory_name_key($name) : null,
        'company' => $company,
        'company_key' => $company !== null ? directory_company_key($company) : null,
        'email_key' => directory_email_key($in['email'] ?? null),
        'company_vals' => $clean($companyVals),
        'contact_vals' => $clean($contactVals),
    ];
}

/**
 * Finds or creates the person and/or company described by $in, adds the role,
 * and records the link. Returns ['contact_id' => ?int, 'company_id' => ?int,
 * 'created_contact' => bool, 'created_company' => bool].
 *
 * $in: contact_id, company_id, name, company, the DIRECTORY_CONTACT_FIELDS, and
 *      company_phone, company_email, company_address, company_city,
 *      company_state, company_website (and union_status, which goes on the
 *      company when there is one).
 * $opt: role, link => [source, source_id, project_number, label],
 *       overwrite (bool: an explicit edit of this person, not just a mention),
 *       by (who is saving).
 */
function directory_resolve(mysqli $conn, array $in, array $opt = []): array
{
    $overwrite = !empty($opt['overwrite']);
    $by = $opt['by'] ?? null;
    $role = directory_clean($opt['role'] ?? null);
    $out = ['contact_id' => null, 'company_id' => null, 'created_contact' => false, 'created_company' => false];

    $p = directory_prepare($in);
    $name = $p['name'];
    $companyName = $p['company'];
    $companyVals = $p['company_vals'];

    // ----- company
    $companyId = isset($in['company_id']) && (int)$in['company_id'] > 0 ? (int)$in['company_id'] : null;
    if ($companyId !== null && !directory_row($conn, 'SELECT 1 FROM directory_companies WHERE company_id = ?', [$companyId])) {
        $companyId = null;
    }
    if ($companyId === null && $companyName !== null) {
        $key = directory_company_key($companyName);
        $found = directory_row($conn, 'SELECT company_id FROM directory_companies WHERE name_key = ?', [$key]);
        if ($found) {
            $companyId = (int)$found['company_id'];
        } else {
            // ON DUPLICATE: two saves creating the same company at once get the same row.
            $st = directory_q($conn, 'INSERT INTO directory_companies (name, name_key, created_by) VALUES (?, ?, ?)
                                      ON DUPLICATE KEY UPDATE company_id = LAST_INSERT_ID(company_id)', [$companyName, $key, $by]);
            $companyId = (int)$conn->insert_id;
            $out['created_company'] = $st->affected_rows === 1;
            $st->close();
        }
    }
    if ($companyId !== null) {
        directory_apply($conn, 'directory_companies', 'company_id', $companyId, $companyVals, DIRECTORY_COMPANY_FIELDS, $overwrite && $name === null);
        if ($role !== null) directory_q($conn, 'INSERT IGNORE INTO directory_company_roles (company_id, role) VALUES (?, ?)', [$companyId, $role])->close();
    }
    $out['company_id'] = $companyId;

    // ----- person
    $contactId = isset($in['contact_id']) && (int)$in['contact_id'] > 0 ? (int)$in['contact_id'] : null;
    $current = $contactId !== null ? directory_row($conn, 'SELECT contact_id, company_id FROM directory_contacts WHERE contact_id = ?', [$contactId]) : null;
    if ($contactId !== null && !$current) $contactId = null;

    if ($contactId === null && $name !== null) {
        $contactId = directory_match_contact($conn, $name, $p['email_key'], $companyId);
        if ($contactId !== null) $current = directory_row($conn, 'SELECT contact_id, company_id FROM directory_contacts WHERE contact_id = ?', [$contactId]);
    }
    if ($contactId === null && $name !== null) {
        directory_q($conn, 'INSERT INTO directory_contacts (full_name, name_key, company_id, created_by) VALUES (?, ?, ?, ?)',
            [$name, directory_name_key($name), $companyId, $by])->close();
        $contactId = (int)$conn->insert_id;
        $out['created_contact'] = true;
        $current = ['contact_id' => $contactId, 'company_id' => $companyId];
    }
    if ($contactId !== null) {
        $vals = $p['contact_vals'];
        if ($companyId !== null) $vals['union_status'] = null; // union is the company's
        directory_apply($conn, 'directory_contacts', 'contact_id', $contactId, $vals, DIRECTORY_CONTACT_FIELDS, $overwrite);
        if ($vals['email'] ?? null) {
            directory_q($conn, 'UPDATE directory_contacts SET email_key = LOWER(TRIM(email)) WHERE contact_id = ?', [$contactId])->close();
        }
        if ($overwrite && $name !== null) {
            directory_q($conn, 'UPDATE directory_contacts SET full_name = ?, name_key = ? WHERE contact_id = ?',
                [$name, directory_name_key($name), $contactId])->close();
        }
        // Give the person their company when they had none (or on an explicit edit).
        if ($companyId !== null && ($overwrite || empty($current['company_id']))) {
            directory_q($conn, 'UPDATE directory_contacts SET company_id = ? WHERE contact_id = ?', [$companyId, $contactId])->close();
        }
        if ($role !== null) directory_q($conn, 'INSERT IGNORE INTO directory_contact_roles (contact_id, role) VALUES (?, ?)', [$contactId, $role])->close();
    }
    $out['contact_id'] = $contactId;

    // ----- link
    if (!empty($opt['link'])) {
        [$source, $sourceId] = $opt['link'];
        $project = directory_clean($opt['link'][2] ?? null);
        $label = directory_clean($opt['link'][3] ?? null);
        if ($contactId === null && $companyId === null) {
            directory_q($conn, 'DELETE FROM directory_links WHERE source = ? AND source_id = ?', [$source, (int)$sourceId])->close();
        } else {
            directory_q($conn, 'INSERT INTO directory_links (source, source_id, contact_id, company_id, role, project_number, label)
                                VALUES (?, ?, ?, ?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE contact_id = VALUES(contact_id), company_id = VALUES(company_id),
                                  role = VALUES(role), project_number = VALUES(project_number), label = VALUES(label)',
                [$source, (int)$sourceId, $contactId, $companyId, $role, $project, $label])->close();
        }
    }
    return $out;
}

/** The person this name/email/company most likely is, or null. See the rules at the top. */
function directory_match_contact(mysqli $conn, string $name, ?string $emailKey, ?int $companyId): ?int
{
    $nameKey = directory_name_key($name);
    if ($emailKey !== null) {
        foreach (directory_rows($conn, 'SELECT contact_id, name_key FROM directory_contacts WHERE email_key = ? ORDER BY contact_id', [$emailKey]) as $r) {
            if ($r['name_key'] === $nameKey) return (int)$r['contact_id'];
        }
    }
    if ($companyId !== null) {
        $r = directory_row($conn, 'SELECT contact_id FROM directory_contacts WHERE name_key = ? AND company_id = ? ORDER BY contact_id LIMIT 1', [$nameKey, $companyId]);
        if ($r) return (int)$r['contact_id'];
    }
    $same = directory_rows($conn, 'SELECT contact_id, company_id FROM directory_contacts WHERE name_key = ? ORDER BY contact_id LIMIT 3', [$nameKey]);
    if (count($same) === 1 && ($companyId === null || $same[0]['company_id'] === null)) {
        return (int)$same[0]['contact_id'];
    }
    return null;
}

/** Writes the given values: into empty fields only, or over everything when $overwrite. */
function directory_apply(mysqli $conn, string $table, string $pk, int $id, array $vals, array $fields, bool $overwrite): void
{
    $vals = array_filter(array_map('directory_clean', array_intersect_key($vals, array_flip($fields))), fn($v) => $v !== null);
    if (!$vals) return;
    $row = directory_row($conn, "SELECT " . implode(', ', array_keys($vals)) . " FROM $table WHERE $pk = ?", [$id]);
    if (!$row) return;
    $set = [];
    $params = [];
    foreach ($vals as $f => $v) {
        $have = directory_clean($row[$f] ?? null);
        if ($have === $v || (!$overwrite && $have !== null)) continue;
        $set[] = "$f = ?";
        $params[] = $v;
    }
    if (!$set) return;
    $params[] = $id;
    directory_q($conn, "UPDATE $table SET " . implode(', ', $set) . " WHERE $pk = ?", $params)->close();
}

// ---------------------------------------------------------------- sync with page tables

/**
 * Brings the directory up to date with some rows of a page table (all rows when
 * $ids is null; or rows matching $where/$params, e.g. 'part_name = ?').
 * Throws on a database error; pages use directory_after_save() instead.
 */
function directory_sync(mysqli $conn, string $source, ?array $ids = null, ?string $where = null, array $params = [], ?string $by = null, ?int $pick = null): int
{
    $def = directory_sources()[$source] ?? null;
    if (!$def) throw new InvalidArgumentException("Unknown directory source $source");
    $exists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($def['table']) . "'");
    if (!$exists || $exists->num_rows === 0) return 0;

    $sql = $def['sql'];
    if ($ids !== null) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return 0;
        $sql .= ' WHERE ' . $def['pk'] . ' IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $params = $ids;
    } elseif ($where !== null) {
        $sql .= ' WHERE ' . $where;
    }
    $rows = directory_rows($conn, $sql, $params);
    if (!$rows) return 0;

    // Who each row is linked to now, and that person's name.
    $linked = [];
    $sids = array_map(fn($r) => (int)$r['source_id'], $rows);
    foreach (array_chunk($sids, 500) as $chunk) {
        foreach (directory_rows($conn, 'SELECT l.source_id, l.contact_id, c.name_key FROM directory_links l
                                         LEFT JOIN directory_contacts c ON c.contact_id = l.contact_id
                                        WHERE l.source = ? AND l.source_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')',
                                     array_merge([$source], $chunk)) as $l) {
            $linked[(int)$l['source_id']] = $l;
        }
    }
    // The person picked from the directory on the page (one row only), if the name still agrees.
    $picked = null;
    if ($pick !== null && $pick > 0 && count($rows) === 1) {
        $picked = directory_row($conn, 'SELECT contact_id, name_key FROM directory_contacts WHERE contact_id = ?', [$pick]);
    }
    foreach ($rows as $r) {
        $sid = (int)$r['source_id'];
        $in = $r;
        $link = $linked[$sid] ?? null;
        $sticky = !empty($def['sticky']) && $link !== null && $link['contact_id'] !== null;
        if ($sticky) {
            // The row is the person: an edit there is an edit of the person.
            $in['contact_id'] = $link['contact_id'];
        } else {
            $nameKey = directory_prepare($r)['name_key'];
            if ($nameKey !== null && $picked && $picked['name_key'] === $nameKey) {
                $in['contact_id'] = $picked['contact_id'];
            } elseif ($nameKey !== null && $link !== null && $link['contact_id'] !== null && $link['name_key'] === $nameKey) {
                // Same name as before: still the same person, even if other details changed.
                $in['contact_id'] = $link['contact_id'];
            }
        }
        directory_resolve($conn, $in, [
            'role' => directory_clean($r['role'] ?? null) ?? ($def['role'] ?? null),
            'link' => [$source, $sid, $r['project_number'] ?? null, $r['label'] ?? null],
            'overwrite' => $sticky && $ids !== null,
            'by' => $by,
        ]);
    }
    return count($rows);
}

/** Drops links whose page row no longer exists (after any delete). Returns how many. */
function directory_prune(mysqli $conn, string $source): int
{
    $def = directory_sources()[$source] ?? null;
    if (!$def) return 0;
    $st = directory_q($conn, 'DELETE l FROM directory_links l LEFT JOIN `' . $def['table'] . '` t ON t.`' . $def['pk'] . '` = l.source_id
                              WHERE l.source = ? AND t.`' . $def['pk'] . '` IS NULL', [$source]);
    $n = $st->affected_rows;
    $st->close();
    return $n;
}

/**
 * Everything, from every page table: the first fill, and a safe repair at any
 * time (running it twice changes nothing). Same rules as directory_resolve(),
 * but matched in memory and written in batches: a few hundred queries instead
 * of ten per row, which matters on a database across the network.
 */
function directory_backfill(mysqli $conn): array
{
    $sources = directory_sources();
    $only = fn(array $r, array $fields) => array_filter(array_map('directory_clean', array_intersect_key($r, array_flip($fields))), fn($v) => $v !== null);

    // ----- what the directory holds now
    $companies = [];   // name_key => [id, name, vals, dirty, roles]
    $companyKeyById = [];
    foreach (directory_rows($conn, 'SELECT * FROM directory_companies ORDER BY company_id') as $r) {
        $companies[$r['name_key']] = ['id' => (int)$r['company_id'], 'name' => $r['name'], 'vals' => $only($r, DIRECTORY_COMPANY_FIELDS), 'dirty' => []];
        $companyKeyById[(int)$r['company_id']] = $r['name_key'];
    }
    $contacts = [];    // ref => [id, name, name_key, email_key, company (key), vals, dirty, company_dirty]
    $byEmail = $byName = $byNameCompany = [];
    $index = function (string $ref) use (&$contacts, &$byEmail, &$byName, &$byNameCompany) {
        $c = $contacts[$ref];
        if (!in_array($ref, $byName[$c['name_key']] ?? [], true)) $byName[$c['name_key']][] = $ref;
        if ($c['email_key'] !== null && !in_array($ref, $byEmail[$c['email_key']] ?? [], true)) $byEmail[$c['email_key']][] = $ref;
        if ($c['company'] !== null) $byNameCompany[$c['name_key'] . '|' . $c['company']] ??= $ref;
    };
    foreach (directory_rows($conn, 'SELECT * FROM directory_contacts ORDER BY contact_id') as $r) {
        $ref = 'id' . $r['contact_id'];
        $contacts[$ref] = ['id' => (int)$r['contact_id'], 'name' => $r['full_name'], 'name_key' => $r['name_key'],
            'email_key' => $r['email_key'] ?: null,
            'company' => $r['company_id'] !== null ? ($companyKeyById[(int)$r['company_id']] ?? null) : null,
            'vals' => $only($r, DIRECTORY_CONTACT_FIELDS), 'dirty' => [], 'company_dirty' => false];
        $index($ref);
    }
    $haveContactRoles = $haveCompanyRoles = [];
    foreach (directory_rows($conn, 'SELECT contact_id, role FROM directory_contact_roles') as $r) $haveContactRoles['id' . $r['contact_id'] . '|' . $r['role']] = true;
    foreach (directory_rows($conn, 'SELECT company_id, role FROM directory_company_roles') as $r) {
        if (isset($companyKeyById[(int)$r['company_id']])) $haveCompanyRoles[$companyKeyById[(int)$r['company_id']] . '|' . $r['role']] = true;
    }
    $haveLinks = [];
    foreach (directory_rows($conn, 'SELECT source, source_id, contact_id, company_id, role, project_number, label FROM directory_links') as $r) {
        $haveLinks[$r['source'] . '|' . $r['source_id']] = $r;
    }

    $match = function (string $nameKey, ?string $emailKey, ?string $companyKey) use (&$contacts, &$byEmail, &$byName, &$byNameCompany): ?string {
        foreach ($byEmail[$emailKey ?? ''] ?? [] as $ref) if ($contacts[$ref]['name_key'] === $nameKey) return $ref;
        if ($companyKey !== null && isset($byNameCompany[$nameKey . '|' . $companyKey])) return $byNameCompany[$nameKey . '|' . $companyKey];
        $same = $byName[$nameKey] ?? [];
        if (count($same) === 1 && ($companyKey === null || $contacts[$same[0]]['company'] === null)) return $same[0];
        return null;
    };
    $fill = function (array &$e, array $vals) {
        foreach ($vals as $f => $v) {
            if (!isset($e['vals'][$f])) { $e['vals'][$f] = $v; if ($e['id'] !== null) $e['dirty'][$f] = true; }
        }
    };

    // ----- every page row, in the same order and with the same rules as one save at a time
    $contactRoles = $companyRoles = $wantLinks = [];
    $counts = [];
    $newContactN = 0;
    foreach ($sources as $source => $def) {
        $exists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($def['table']) . "'");
        if (!$exists || $exists->num_rows === 0) { $counts[$source] = 0; continue; }
        $rows = directory_rows($conn, $def['sql']);
        $counts[$source] = count($rows);
        foreach ($rows as $r) {
            $sid = (int)$r['source_id'];
            $p = directory_prepare($r);
            $role = directory_clean($r['role'] ?? null) ?? ($def['role'] ?? null);

            $ck = $p['company_key'];
            if ($ck !== null) {
                $companies[$ck] ??= ['id' => null, 'name' => $p['company'], 'vals' => [], 'dirty' => []];
                $fill($companies[$ck], $p['company_vals']);
                if ($role !== null) $companyRoles[$ck . '|' . $role] = [$ck, $role];
            }

            $ref = null;
            $linked = $haveLinks[$source . '|' . $sid] ?? null;
            $linkedRef = $linked && $linked['contact_id'] !== null && isset($contacts['id' . $linked['contact_id']]) ? 'id' . $linked['contact_id'] : null;
            if (!empty($def['sticky']) && $linkedRef !== null) {
                $ref = $linkedRef;
            } elseif ($p['name'] !== null && $linkedRef !== null && $contacts[$linkedRef]['name_key'] === $p['name_key']) {
                $ref = $linkedRef; // same name as before: still the same person
            } elseif ($p['name'] !== null) {
                $ref = $match($p['name_key'], $p['email_key'], $ck);
                if ($ref === null) {
                    $ref = 'new' . (++$newContactN);
                    $contacts[$ref] = ['id' => null, 'name' => $p['name'], 'name_key' => $p['name_key'], 'email_key' => null,
                        'company' => $ck, 'vals' => [], 'dirty' => [], 'company_dirty' => false];
                }
            }
            if ($ref !== null) {
                $vals = $p['contact_vals'];
                if ($ck !== null) unset($vals['union_status']); // union is the company's
                $fill($contacts[$ref], $vals);
                if ($contacts[$ref]['email_key'] === null && isset($contacts[$ref]['vals']['email'])) {
                    $contacts[$ref]['email_key'] = directory_email_key($contacts[$ref]['vals']['email']);
                }
                if ($ck !== null && $contacts[$ref]['company'] === null) {
                    $contacts[$ref]['company'] = $ck;
                    if ($contacts[$ref]['id'] !== null) $contacts[$ref]['company_dirty'] = true;
                }
                $index($ref);
                if ($role !== null) $contactRoles[$ref . '|' . $role] = [$ref, $role];
            }
            $wantLinks[$source . '|' . $sid] = [$source, $sid, $ref, $ck, $ref === null && $ck === null ? null : $role,
                directory_clean($r['project_number'] ?? null), directory_clean($r['label'] ?? null)];
        }
    }

    // ----- write
    $conn->begin_transaction();
    try {
        // Companies: new ones in batches, then their ids in one read.
        $newCompanies = array_filter($companies, fn($c) => $c['id'] === null);
        $cols = array_merge(['name', 'name_key'], DIRECTORY_COMPANY_FIELDS);
        $batch = [];
        foreach ($newCompanies as $k => $c) {
            $row = [$c['name'], $k];
            foreach (DIRECTORY_COMPANY_FIELDS as $f) $row[] = $c['vals'][$f] ?? null;
            $batch[] = $row;
        }
        directory_insert_batch($conn, 'directory_companies', $cols, $batch, 'ON DUPLICATE KEY UPDATE name = name');
        if ($newCompanies) {
            foreach (directory_rows($conn, 'SELECT company_id, name_key FROM directory_companies') as $r) {
                if (isset($companies[$r['name_key']])) $companies[$r['name_key']]['id'] = (int)$r['company_id'];
            }
        }
        foreach ($companies as $c) {
            if ($c['dirty']) { // only companies that already existed get marked
                $set = []; $params = [];
                foreach (array_keys($c['dirty']) as $f) { $set[] = "$f = ?"; $params[] = $c['vals'][$f]; }
                $params[] = $c['id'];
                directory_q($conn, 'UPDATE directory_companies SET ' . implode(', ', $set) . ' WHERE company_id = ?', $params)->close();
            }
        }
        $companyId = fn(?string $k) => $k !== null ? ($companies[$k]['id'] ?? null) : null;

        // Contacts: one insert each (their ids are needed), updates only where something changed.
        $ccols = array_merge(['full_name', 'name_key', 'company_id', 'email_key'], DIRECTORY_CONTACT_FIELDS);
        $insertContact = 'INSERT INTO directory_contacts (' . implode(', ', $ccols) . ') VALUES (' . implode(', ', array_fill(0, count($ccols), '?')) . ')';
        foreach ($contacts as $ref => $c) {
            if ($c['id'] === null) {
                $row = [$c['name'], $c['name_key'], $companyId($c['company']), $c['email_key']];
                foreach (DIRECTORY_CONTACT_FIELDS as $f) $row[] = $c['vals'][$f] ?? null;
                directory_q($conn, $insertContact, $row)->close();
                $contacts[$ref]['id'] = (int)$conn->insert_id;
            } elseif ($c['dirty'] || $c['company_dirty']) {
                $set = []; $params = [];
                foreach (array_keys($c['dirty']) as $f) { $set[] = "$f = ?"; $params[] = $c['vals'][$f]; }
                if (isset($c['dirty']['email'])) { $set[] = 'email_key = ?'; $params[] = $c['email_key']; }
                if ($c['company_dirty']) { $set[] = 'company_id = ?'; $params[] = $companyId($c['company']); }
                $params[] = $c['id'];
                directory_q($conn, 'UPDATE directory_contacts SET ' . implode(', ', $set) . ' WHERE contact_id = ?', $params)->close();
            }
        }
        $contactId = fn(?string $ref) => $ref !== null ? ($contacts[$ref]['id'] ?? null) : null;

        // Roles
        $rows = [];
        foreach ($contactRoles as [$ref, $role]) if (!isset($haveContactRoles['id' . $contactId($ref) . '|' . $role])) $rows[] = [$contactId($ref), $role];
        directory_insert_batch($conn, 'directory_contact_roles', ['contact_id', 'role'], $rows, '', 'INSERT IGNORE');
        $rows = [];
        foreach ($companyRoles as $key => [$ck, $role]) if (!isset($haveCompanyRoles[$key])) $rows[] = [$companyId($ck), $role];
        directory_insert_batch($conn, 'directory_company_roles', ['company_id', 'role'], $rows, '', 'INSERT IGNORE');

        // Links: write the changed ones, drop the ones whose row no longer names anybody.
        $rows = []; $drop = [];
        foreach ($wantLinks as $key => [$source, $sid, $ref, $ck, $role, $project, $label]) {
            $cid = $contactId($ref); $coid = $companyId($ck);
            $have = $haveLinks[$key] ?? null;
            if ($cid === null && $coid === null) { if ($have) $drop[$source][] = $sid; continue; }
            if ($have && (string)$have['contact_id'] === (string)$cid && (string)$have['company_id'] === (string)$coid
                && $have['role'] === $role && $have['project_number'] === $project && $have['label'] === $label) continue;
            $rows[] = [$source, $sid, $cid, $coid, $role, $project, $label];
        }
        directory_insert_batch($conn, 'directory_links', ['source', 'source_id', 'contact_id', 'company_id', 'role', 'project_number', 'label'], $rows,
            'ON DUPLICATE KEY UPDATE contact_id = VALUES(contact_id), company_id = VALUES(company_id), role = VALUES(role),
             project_number = VALUES(project_number), label = VALUES(label)');
        foreach ($drop as $source => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                directory_q($conn, 'DELETE FROM directory_links WHERE source = ? AND source_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')',
                    array_merge([$source], $chunk))->close();
            }
        }
        foreach (array_keys($sources) as $source) directory_prune($conn, $source);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return $counts;
}

/** Multi-row INSERT in chunks of 200 rows. */
function directory_insert_batch(mysqli $conn, string $table, array $cols, array $rows, string $suffix = '', string $verb = 'INSERT'): void
{
    $tuple = '(' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    foreach (array_chunk($rows, 200) as $chunk) {
        $sql = "$verb INTO $table (" . implode(', ', $cols) . ') VALUES ' . implode(', ', array_fill(0, count($chunk), $tuple)) . ' ' . $suffix;
        directory_q($conn, $sql, array_merge(...$chunk))->close();
    }
}

/**
 * For pages, after saving rows of a source. Never throws. $pick: the person
 * chosen from the directory on the page (the contact field's contact_id), used
 * when one row was saved and its name still matches that person.
 */
function directory_after_save(mysqli $conn, string $source, ?array $ids = null, ?string $where = null, array $params = [], $pick = null): void
{
    try {
        if (!directory_ensure($conn)) return;
        $by = function_exists('current_email') ? current_email() : ($_SESSION['email'] ?? null);
        $pick = is_numeric($pick) && (int)$pick > 0 ? (int)$pick : null;
        directory_sync($conn, $source, $ids, $where, $params, $by, $pick);
        directory_prune($conn, $source);
    } catch (Throwable $e) {
        error_log("directory_after_save($source): " . $e->getMessage());
    }
}

/** For pages, after deleting rows of one or more sources. Never throws. */
function directory_after_delete(mysqli $conn, string ...$sources): void
{
    try {
        if (!directory_ensure($conn)) return;
        foreach ($sources as $s) directory_prune($conn, $s);
    } catch (Throwable $e) {
        error_log('directory_after_delete: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------- search

/**
 * People and companies matching $q (name, email, phone or company), best first.
 * $role puts people/companies with that role first; others follow when there
 * is room. $company (a company name) puts its people first, and with an empty
 * $q lists just its people: the contact field shows them once a company is chosen.
 */
function directory_search(mysqli $conn, string $q, ?string $role = null, int $limit = 20, ?string $company = null): array
{
    $limit = max(1, min(100, $limit));
    $key = directory_name_key($q);
    $digits = preg_replace('/\D+/', '', $q);
    $role = directory_clean($role) ?? '';
    $companyKey = directory_clean($company) !== null ? directory_company_key($company) : '';
    if (mb_strlen($key, 'UTF-8') < 2) $key = '';   // one letter matches nearly everybody
    $onlyCompany = $key === '' && strlen($digits) < 3;
    if ($onlyCompany && $companyKey === '') return [];

    // rank_: how well the name matches (0 starts, 1 a word starts, 2 anywhere),
    // +3 without the wanted role, +1 for a person at another company than asked.
    $nameRank = fn(string $col) => $onlyCompany ? '0' : "(CASE WHEN $col LIKE ? THEN 0 WHEN $col LIKE ? THEN 1 ELSE 2 END)";
    $nameParams = $onlyCompany ? [] : [$key . '%', '% ' . $key . '%'];
    $any = '%' . $key . '%';
    $emailLike = '%' . mb_strtolower(trim($q), 'UTF-8') . '%';

    // ----- people
    $params = $nameParams;
    $params[] = $role; $params[] = $role;
    $params[] = $companyKey; $params[] = $companyKey;
    if ($onlyCompany) {
        $where = 'co.name_key = ?';
        $params[] = $companyKey;
    } else {
        $where = 'c.name_key LIKE ? OR co.name_key LIKE ? OR c.email_key LIKE ?';
        array_push($params, $any, $any, $emailLike);
        if (strlen($digits) >= 3) {
            $where .= " OR REGEXP_REPLACE(IFNULL(c.phone,''), '[^0-9]', '') LIKE ? OR REGEXP_REPLACE(IFNULL(c.mobile,''), '[^0-9]', '') LIKE ?";
            array_push($params, '%' . $digits . '%', '%' . $digits . '%');
        }
    }
    $params[] = $limit;
    $people = directory_rows($conn,
        "SELECT c.contact_id, c.full_name, c.job_title, c.email, c.phone, c.mobile, c.address, c.city, c.state, c.website,
                c.company_id, co.name AS company, co.phone AS company_phone, co.email AS company_email,
                co.address AS company_address, COALESCE(co.union_status, c.union_status) AS union_status,
                (SELECT GROUP_CONCAT(r.role ORDER BY r.role SEPARATOR '|') FROM directory_contact_roles r WHERE r.contact_id = c.contact_id) AS roles,
                " . $nameRank('c.name_key') . "
                  + (CASE WHEN ? <> '' AND NOT EXISTS (SELECT 1 FROM directory_contact_roles r2 WHERE r2.contact_id = c.contact_id AND r2.role = ?) THEN 3 ELSE 0 END)
                  + (CASE WHEN ? <> '' AND IFNULL(co.name_key, '') <> ? THEN 1 ELSE 0 END) AS rank_
           FROM directory_contacts c
           LEFT JOIN directory_companies co ON co.company_id = c.company_id
          WHERE $where
          ORDER BY rank_, c.full_name
          LIMIT ?",
        $params);

    // ----- companies (not when listing one company's people)
    $companies = [];
    if (!$onlyCompany) {
        $params = $nameParams;
        array_push($params, $role, $role, $any, $emailLike, $limit);
        $companies = directory_rows($conn,
            "SELECT co.company_id, co.name, co.phone, co.email, co.address, co.city, co.state, co.website, co.union_status,
                    (SELECT GROUP_CONCAT(r.role ORDER BY r.role SEPARATOR '|') FROM directory_company_roles r WHERE r.company_id = co.company_id) AS roles,
                    (SELECT COUNT(*) FROM directory_contacts c WHERE c.company_id = co.company_id) AS people,
                    " . $nameRank('co.name_key') . "
                      + (CASE WHEN ? <> '' AND NOT EXISTS (SELECT 1 FROM directory_company_roles r2 WHERE r2.company_id = co.company_id AND r2.role = ?) THEN 3 ELSE 0 END) AS rank_
               FROM directory_companies co
              WHERE co.name_key LIKE ? OR LOWER(IFNULL(co.email,'')) LIKE ?
              ORDER BY rank_, co.name
              LIMIT ?",
            $params);
    }

    $out = [];
    foreach ($people as $p) {
        $out[] = ['type' => 'contact', 'rank' => (int)$p['rank_'], 'contact_id' => (int)$p['contact_id'],
            'name' => $p['full_name'], 'job_title' => $p['job_title'], 'email' => $p['email'], 'phone' => $p['phone'],
            'mobile' => $p['mobile'], 'address' => $p['address'], 'city' => $p['city'], 'state' => $p['state'], 'website' => $p['website'],
            'company_id' => $p['company_id'] !== null ? (int)$p['company_id'] : null, 'company' => $p['company'],
            'company_phone' => $p['company_phone'], 'company_email' => $p['company_email'], 'company_address' => $p['company_address'],
            'union_status' => $p['union_status'], 'roles' => $p['roles'] ? explode('|', $p['roles']) : []];
    }
    foreach ($companies as $c) {
        $out[] = ['type' => 'company', 'rank' => (int)$c['rank_'] + 1, 'company_id' => (int)$c['company_id'],
            'name' => $c['name'], 'phone' => $c['phone'], 'email' => $c['email'], 'address' => $c['address'],
            'city' => $c['city'], 'state' => $c['state'], 'website' => $c['website'], 'union_status' => $c['union_status'],
            'people' => (int)$c['people'], 'roles' => $c['roles'] ? explode('|', $c['roles']) : []];
    }
    usort($out, fn($a, $b) => $a['rank'] <=> $b['rank'] ?: strcasecmp($a['name'], $b['name']));
    return array_slice($out, 0, $limit);
}

/** A Maps service was renamed: the role people and companies got from it follows. Never throws. */
function directory_rename_role(mysqli $conn, string $old, string $new, string $source): void
{
    try {
        if (!directory_ensure($conn) || trim($old) === '' || trim($new) === '') return;
        foreach (['directory_contact_roles', 'directory_company_roles'] as $t) {
            directory_q($conn, "UPDATE IGNORE $t SET role = ? WHERE role = ?", [$new, $old])->close();
            directory_q($conn, "DELETE FROM $t WHERE role = ?", [$old])->close(); // those that already had the new name
        }
        directory_q($conn, 'UPDATE directory_links SET role = ? WHERE role = ? AND source = ?', [$new, $old, $source])->close();
    } catch (Throwable $e) {
        error_log('directory_rename_role: ' . $e->getMessage());
    }
}
