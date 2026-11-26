
<?php
declare(strict_types=1);
session_start();

/* CHANGE YOUR ADMIN PASSWORD HERE */
const ADMIN_PASSWORD = 'ChangeThis123!';

const DATA_DIR = __DIR__.'/storage';
const MOVIE_DIR = DATA_DIR.'/movies';
const TEMP_DIR = DATA_DIR.'/chunks';
const MOVIES_FILE = DATA_DIR.'/movies.json';

const MAX_FILE_BYTES = 5 * 1024 * 1024 * 1024;
const CHUNK_SIZE = 5 * 1024 * 1024;

foreach ([DATA_DIR, MOVIE_DIR, TEMP_DIR] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

if (!file_exists(MOVIES_FILE)) {
    file_put_contents(MOVIES_FILE, '[]', LOCK_EX);
}

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function movies_read(): array {
    $data = json_decode((string)file_get_contents(MOVIES_FILE), true);
    return is_array($data) ? $data : [];
}

function movies_write(array $movies): bool {
    return file_put_contents(
        MOVIES_FILE,
        json_encode(
            array_values($movies),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        ),
        LOCK_EX
    ) !== false;
}

function json_out(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function logged_in(): bool {
    return !empty($_SESSION['sf_admin']);
}

/* LOGOUT */
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: admin.php');
    exit;
}

/* AJAX ACTIONS */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])) {

    if (!logged_in()) {
        json_out(['ok'=>false,'error'=>'Please login again.'],401);
    }

    if (!hash_equals(
        (string)($_SESSION['sf_csrf'] ?? ''),
        (string)($_POST['csrf'] ?? '')
    )) {
        json_out(['ok'=>false,'error'=>'Security token expired.'],403);
    }

    $action = (string)$_POST['action'];

    /* SAVE UPLOAD CHUNK */
    if ($action === 'chunk') {

        $uploadId = preg_replace(
            '/[^a-zA-Z0-9_-]/',
            '',
            (string)($_POST['upload_id'] ?? '')
        );

        $index = filter_var(
            $_POST['chunk_index'] ?? null,
            FILTER_VALIDATE_INT
        );

        $total = filter_var(
            $_POST['total_chunks'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            !$uploadId ||
            $index === false ||
            $total === false ||
            $index < 0 ||
            $total < 1 ||
            $index >= $total ||
            empty($_FILES['chunk']['tmp_name'])
        ) {
            json_out(['ok'=>false,'error'=>'Invalid upload chunk.'],400);
        }

        if ($_FILES['chunk']['error'] !== UPLOAD_ERR_OK) {
            json_out(['ok'=>false,'error'=>'Chunk upload failed. Check PHP upload settings.'],400);
        }

        $dir = TEMP_DIR.'/'.$uploadId;

        if (!is_dir($dir)) {
            mkdir($dir,0755,true);
        }

        $destination = $dir.'/'.$index.'.part';

        if (!move_uploaded_file(
            $_FILES['chunk']['tmp_name'],
            $destination
        )) {
            json_out(['ok'=>false,'error'=>'Could not save upload chunk.'],500);
        }

        json_out(['ok'=>true]);
    }

    /* JOIN CHUNKS AND SAVE MOVIE */
    if ($action === 'finish') {

        $uploadId = preg_replace(
            '/[^a-zA-Z0-9_-]/',
            '',
            (string)($_POST['upload_id'] ?? '')
        );

        $title = trim((string)($_POST['title'] ?? ''));
        $quality = trim((string)($_POST['quality'] ?? ''));

        $total = filter_var(
            $_POST['total_chunks'] ?? null,
            FILTER_VALIDATE_INT
        );

        $fileSize = filter_var(
            $_POST['file_size'] ?? null,
            FILTER_VALIDATE_INT
        );

        $original = (string)($_POST['file_name'] ?? 'movie.mp4');

        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));

        $allowed = ['mp4','webm','ogv','mov','m4v'];

        if (
            !$uploadId ||
            $title === '' ||
            !preg_match('/^[a-zA-Z0-9 _.-]{1,20}$/',$quality) ||
            $total === false ||
            $total < 1 ||
            $total > 1100 ||
            $fileSize === false ||
            $fileSize < 1 ||
            $fileSize > MAX_FILE_BYTES ||
            !in_array($ext,$allowed,true)
        ) {
            json_out(['ok'=>false,'error'=>'Invalid movie details or file size.'],400);
        }

        $dir = TEMP_DIR.'/'.$uploadId;

        $target = MOVIE_DIR.'/'.$uploadId.'.'.$ext;

        $out = @fopen($target,'wb');

        if (!$out) {
            json_out(['ok'=>false,'error'=>'Cannot write to storage/movies.'],500);
        }

        $written = 0;

        for ($i=0; $i<$total; $i++) {

            $part = $dir.'/'.$i.'.part';

            if (!is_file($part)) {
                fclose($out);
                @unlink($target);
                json_out(['ok'=>false,'error'=>'An upload part is missing. Please retry.'],400);
            }

            $in = fopen($part,'rb');

            while (!feof($in)) {

                $buffer = fread($in,1024*1024);

                if ($buffer === false) break;

                $written += strlen($buffer);

                if (fwrite($out,$buffer) === false) {
                    fclose($in);
                    fclose($out);
                    @unlink($target);
                    json_out(['ok'=>false,'error'=>'Disk write failed.'],500);
                }
            }

            fclose($in);
        }

        fclose($out);

        if ($written !== $fileSize) {
            @unlink($target);
            json_out(['ok'=>false,'error'=>'File size verification failed.'],400);
        }

        $movies = movies_read();

        $source = 'storage/movies/'.$uploadId.'.'.$ext;

        $found = false;

        foreach ($movies as &$movie) {

            if (
                strtolower(trim((string)($movie['title'] ?? ''))) ===
                strtolower($title)
            ) {

                $oldSource = $movie['sources'][$quality] ?? null;

                $movie['sources'][$quality] = $source;

                $found = true;

                if ($oldSource && $oldSource !== $source) {
                    $oldPath = realpath(__DIR__.'/'.$oldSource);
                    $root = realpath(MOVIE_DIR);

                    if ($oldPath && $root &&
                        str_starts_with($oldPath,$root.DIRECTORY_SEPARATOR)) {
                        @unlink($oldPath);
                    }
                }

                break;
            }
        }

        unset($movie);

        if (!$found) {
            $movies[] = [
                'id' => 'm'.bin2hex(random_bytes(8)),
                'title' => $title,
                'sources' => [$quality=>$source],
                'created' => date('c')
            ];
        }

        if (!movies_write($movies)) {
            @unlink($target);
            json_out(['ok'=>false,'error'=>'Could not update movie list.'],500);
        }

        foreach (glob($dir.'/*') ?: [] as $part) {
            @unlink($part);
        }

        @rmdir($dir);

        json_out([
            'ok'=>true,
            'message'=>'Movie uploaded successfully.'
        ]);
    }

    /* DELETE MOVIE */
    if ($action === 'delete') {

        $id = (string)($_POST['movie_id'] ?? '');

        $movies = movies_read();

        $updated = [];
        $deleted = null;

        foreach ($movies as $movie) {

            if (($movie['id'] ?? '') === $id) {
                $deleted = $movie;
            } else {
                $updated[] = $movie;
            }
        }

        if (!$deleted) {
            json_out(['ok'=>false,'error'=>'Movie not found.'],404);
        }

        $root = realpath(MOVIE_DIR);

        foreach (($deleted['sources'] ?? []) as $source) {

            $path = realpath(__DIR__.'/'.$source);

            if (
                $path &&
                $root &&
                str_starts_with($path,$root.DIRECTORY_SEPARATOR)
            ) {
                @unlink($path);
            }
        }

        if (!movies_write($updated)) {
            json_out(['ok'=>false,'error'=>'Could not update movie list.'],500);
        }

        json_out(['ok'=>true]);
    }

    json_out(['ok'=>false,'error'=>'Unknown action.'],400);
}

/* ADMIN LOGIN */
$error = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['login_password'])
) {

    if (hash_equals(
        ADMIN_PASSWORD,
        (string)$_POST['login_password']
    )) {

        session_regenerate_id(true);

        $_SESSION['sf_admin'] = true;
        $_SESSION['sf_csrf'] = bin2hex(random_bytes(32));

        header('Location: admin.php');
        exit;

    } else {
        $error = 'Incorrect password.';
    }
}

/* LOGIN PAGE */
if (!logged_in()):
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>SIBIL FACTORY Admin Login</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    background:#080808;
    color:white;
    font-family:Arial;
    min-height:100vh;
    display:grid;
    place-items:center;
}
.login{
    width:min(92%,390px);
    background:#151515;
    border:1px solid #333;
    border-radius:14px;
    padding:30px;
}
h1{font-size:24px;margin:0 0 10px}
b{color:#ed1028}
p{color:#aaa;font-size:13px}
input,button{
    width:100%;
    padding:14px;
    border-radius:8px;
    font-size:15px;
    margin-top:13px;
}
input{
    background:#080808;
    border:1px solid #444;
    color:white;
}
button{
    border:0;
    background:#ed1028;
    color:white;
    font-weight:bold;
    cursor:pointer;
}
.error{color:#ff7777}
</style>
</head>

<body>

<form class="login" method="post">

    <h1>SIBIL <b>FACTORY</b></h1>

    <p>Administrator Login</p>

    <?php if ($error): ?>
        <p class="error"><?=h($error)?></p>
    <?php endif; ?>

    <input
        type="password"
        name="login_password"
        placeholder="Admin Password"
        required
    >

    <button type="submit">LOGIN</button>

</form>

</body>
</html>

<?php
exit;
endif;

/* ADMIN DASHBOARD */
$_SESSION['sf_csrf'] = $_SESSION['sf_csrf'] ?? bin2hex(random_bytes(32));

$csrf = $_SESSION['sf_csrf'];
$movies = movies_read();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">

<title>SIBIL FACTORY Admin Panel</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    background:#090909;
    color:white;
    font-family:Arial,sans-serif;
}
header{
    padding:18px 5%;
    background:#121212;
    border-bottom:1px solid #292929;
    display:flex;
    justify-content:space-between;
    align-items:center;
}
h1{font-size:21px;margin:0}
b,.red{color:#ed1028}
a{
    color:white;
    text-decoration:none;
    background:#292929;
    padding:10px 14px;
    border-radius:7px;
    font-size:13px;
}
.wrap{
    max-width:1050px;
    margin:28px auto;
    padding:0 4%;
}
.panel{
    background:#151515;
    border:1px solid #303030;
    border-radius:12px;
    padding:22px;
    margin-bottom:22px;
}
h2{
    font-size:19px;
    margin:0 0 20px;
}
.field{margin-bottom:15px}
label{
    display:block;
    color:#bbb;
    font-size:13px;
    margin-bottom:8px;
}
input{
    width:100%;
    padding:13px;
    background:#090909;
    border:1px solid #414141;
    border-radius:7px;
    color:white;
    font-size:14px;
}
button{
    border:0;
    background:#ed1028;
    color:white;
    padding:12px 18px;
    border-radius:7px;
    font-weight:bold;
    cursor:pointer;
}
button:disabled{
    opacity:.5;
    cursor:wait;
}
.hint{
    color:#888;
    font-size:12px;
    line-height:1.6;
}
.progress{
    height:10px;
    background:#333;
    border-radius:20px;
    overflow:hidden;
    margin:15px 0;
}
.bar{
    height:100%;
    width:0%;
    background:#ed1028;
    transition:width .15s;
}
.status{
    font-size:13px;
    color:#ccc;
}
.grid{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:12px;
}
.movie{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    border-top:1px solid #303030;
    padding:15px 0;
}
.movie small{
    display:block;
    color:#888;
    margin-top:5px;
}
.delete{
    background:#333;
    color:#ff7777;
}
@media(max-width:600px){
    .grid{grid-template-columns:1fr}
    .panel{padding:16px}
    .wrap{margin:18px auto}
}
</style>
</head>

<body>

<header>

    <h1>SIBIL <b>FACTORY</b> <span class="red">/ ADMIN</span></h1>

    <a href="?logout=1">LOGOUT</a>

</header>

<div class="wrap">

    <!-- UPLOAD SECTION -->

    <section class="panel">

        <h2>Upload Movie / Add Quality</h2>

        <div class="field">
            <label>Movie Title</label>
            <input
                type="text"
                id="title"
                placeholder="Enter movie title"
            >
        </div>

        <div class="grid">

            <div class="field">
                <label>Video Quality</label>
                <input
                    type="text"
                    id="quality"
                    value="720p"
                    placeholder="480p / 720p / 1080p"
                >
            </div>

            <div class="field">
                <label>Select Movie File</label>
                <input
                    type="file"
                    id="file"
                    accept=".mp4,.webm,.ogv,.mov,.m4v,video/*"
                >
            </div>

        </div>

        <p class="hint">
            Supported formats: MP4, WebM, OGV, MOV, M4V.
            Maximum application file size: 5 GB.
            You can select a movie downloaded from Telegram
            using your phone or computer.
            To add another quality, use the same movie title
            and a different quality label.
        </p>

        <br>

        <button id="uploadBtn" onclick="uploadMovie()">
            UPLOAD MOVIE
        </button>

        <div class="progress">
            <div class="bar" id="bar"></div>
        </div>

        <div class="status" id="status">
            Waiting for upload...
        </div>

    </section>

    <!-- MOVIE LIST -->

    <section class="panel">

        <h2>Movie Library (<?=count($movies)?>)</h2>

        <?php if (!$movies): ?>

            <p class="hint">No movies uploaded yet.</p>

        <?php endif; ?>

        <?php foreach ($movies as $movie): ?>

            <div class="movie">

                <div>

                    <strong><?=h($movie['title'] ?? 'Untitled')?></strong>

                    <small>
                        <?=h(implode(', ',array_keys($movie['sources'] ?? [])))?>
                    </small>

                </div>

                <button
                    class="delete"
                    onclick="deleteMovie(<?=json_encode((string)$movie['id'])?>)"
                >
                    DELETE
                </button>

            </div>

        <?php endforeach; ?>

    </section>

</div>

<script>
const CSRF = <?=json_encode($csrf)?>;

const CHUNK_SIZE = 5 * 1024 * 1024;

async function postData(data) {

    const response = await fetch('admin.php', {
        method:'POST',
        body:data
    });

    const result = await response.json();

    if (!response.ok || !result.ok) {
        throw new Error(result.error || 'Request failed');
    }

    return result;
}

function setStatus(message,percent) {

    document.getElementById('status').textContent = message;

    document.getElementById('bar').style.width =
        percent + '%';
}

async function uploadMovie() {

    const title =
        document.getElementById('title').value.trim();

    const quality =
        document.getElementById('quality').value.trim();

    const file =
        document.getElementById('file').files[0];

    const button =
        document.getElementById('uploadBtn');

    if (!title || !quality || !file) {
        alert('Enter movie title, quality and select a file.');
        return;
    }

    if (file.size > 5 * 1024 * 1024 * 1024) {
        alert('Maximum file size is 5 GB.');
        return;
    }

    if (!/\.(mp4|webm|ogv|mov|m4v)$/i.test(file.name)) {
        alert('Unsupported video format.');
        return;
    }

    if (!/^[a-zA-Z0-9 _.-]{1,20}$/.test(quality)) {
        alert('Use a quality label such as 480p, 720p or 1080p.');
        return;
    }

    button.disabled = true;

    const uploadId =
        'up_' + crypto.randomUUID().replaceAll('-','');

    const totalChunks =
        Math.ceil(file.size / CHUNK_SIZE);

    try {

        /* UPLOAD FILE IN SMALL CHUNKS */

        for (let i = 0; i < totalChunks; i++) {

            const start = i * CHUNK_SIZE;

            const end = Math.min(
                file.size,
                start + CHUNK_SIZE
            );

            const chunk = file.slice(start,end);

            const form = new FormData();

            form.append('action','chunk');
            form.append('csrf',CSRF);
            form.append('upload_id',uploadId);
            form.append('chunk_index',i);
            form.append('total_chunks',totalChunks);

            form.append(
                'chunk',
                chunk,
                file.name
            );

            await postData(form);

            const progress = Math.round(
                ((i + 1) / totalChunks) * 95
            );

            setStatus(
                'Uploading ' + file.name + ' — ' + progress + '%',
                progress
            );
        }

        /* FINISH UPLOAD */

        const form = new FormData();

        form.append('action','finish');
        form.append('csrf',CSRF);
        form.append('upload_id',uploadId);
        form.append('title',title);
        form.append('quality',quality);
        form.append('total_chunks',totalChunks);
        form.append('file_size',file.size);
        form.append('file_name',file.name);

        await postData(form);

        setStatus('Upload completed successfully!',100);

        alert('Movie uploaded successfully!');

        location.reload();

    } catch (error) {

        setStatus('Upload failed: ' + error.message,0);

        alert(error.message);

    } finally {

        button.disabled = false;

    }
}

/* DELETE MOVIE */

async function deleteMovie(id) {

    if (!confirm('Are you sure you want to delete this movie and its video files?')) {
        return;
    }

    const form = new FormData();

    form.append('action','delete');
    form.append('csrf',CSRF);
    form.append('movie_id',id);

    try {

        await postData(form);

        alert('Movie deleted successfully.');

        location.reload();

    } catch(error) {

        alert(error.message);

    }
}
</script>

</body>
</html>