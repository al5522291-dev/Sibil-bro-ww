
<?php
declare(strict_types=1);
session_start();

define('DATA_DIR', __DIR__.'/storage');
define('MOVIE_DIR', DATA_DIR.'/movies');
define('MOVIES_FILE', DATA_DIR.'/movies.json');

foreach ([DATA_DIR, MOVIE_DIR] as $dir) {
    if (!is_dir($dir)) mkdir($dir, 0755, true);
}
if (!file_exists(MOVIES_FILE)) {
    file_put_contents(MOVIES_FILE, '[]', LOCK_EX);
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$movies = json_decode(file_get_contents(MOVIES_FILE), true);
if (!is_array($movies)) $movies = [];

$publicMovies = [];
foreach ($movies as $movie) {
    if (!empty($movie['id']) && !empty($movie['sources']) && is_array($movie['sources'])) {
        $publicMovies[$movie['id']] = [
            'title' => $movie['title'] ?? 'Untitled',
            'sources' => $movie['sources']
        ];
    }
}
$displayMovies = array_reverse($movies);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#080808">
<title>SIBIL FACTORY - Movies</title>

<style>
* {
    margin:0;
    padding:0;
    box-sizing:border-box;
}
body {
    background:#080808;
    color:white;
    font-family:Arial, sans-serif;
}
header {
    background:#101010;
    padding:17px 5%;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:20px;
    position:sticky;
    top:0;
    z-index:10;
    border-bottom:1px solid #292929;
}
.logo {
    font-size:23px;
    font-weight:900;
    white-space:nowrap;
    letter-spacing:1px;
}
.logo span {
    color:#ed1028;
}
.search {
    width:50%;
    max-width:550px;
}
.search input {
    width:100%;
    padding:13px 16px;
    border:1px solid #444;
    border-radius:8px;
    background:#222;
    color:white;
    outline:none;
    font-size:15px;
}
.search input:focus {
    border-color:#ed1028;
}
main {
    max-width:1300px;
    margin:auto;
    padding:28px 5%;
}
.heading {
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:24px;
}
.heading h1 {
    font-size:27px;
}
.heading span {
    color:#999;
    font-size:13px;
}
.movie-grid {
    display:grid;
    grid-template-columns:repeat(auto-fill,minmax(245px,1fr));
    gap:25px 18px;
}
.movie-card {
    cursor:pointer;
    min-width:0;
}
.thumbnail {
    width:100%;
    aspect-ratio:16/9;
    background:linear-gradient(135deg,#292929,#101010);
    border:1px solid #333;
    border-radius:9px;
    display:flex;
    align-items:center;
    justify-content:center;
    position:relative;
    overflow:hidden;
}
.thumbnail:after {
    content:"SIBIL FACTORY";
    font-size:clamp(20px,4vw,35px);
    font-weight:900;
    letter-spacing:3px;
    color:#ffffff20;
}
.play {
    position:absolute;
    width:55px;
    height:55px;
    background:#ed1028;
    border-radius:50%;
    display:grid;
    place-items:center;
    font-size:22px;
    padding-left:4px;
    opacity:0;
    transition:.2s;
}
.movie-card:hover .play {
    opacity:1;
}
.movie-card h3 {
    font-size:16px;
    margin:11px 2px 5px;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
}
.movie-card small {
    color:#999;
    margin-left:2px;
}
.empty {
    padding:50px 15px;
    background:#151515;
    text-align:center;
    color:#aaa;
    border-radius:10px;
}
footer {
    border-top:1px solid #292929;
    padding:25px;
    text-align:center;
    color:#777;
    font-size:13px;
}

/* VIDEO PLAYER */
.modal {
    display:none;
    position:fixed;
    inset:0;
    z-index:100;
    background:#000e;
    align-items:center;
    justify-content:center;
    padding:15px;
}
.modal.open {
    display:flex;
}
.player-box {
    width:100%;
    max-width:1000px;
    background:#111;
    border:1px solid #333;
    border-radius:12px;
    overflow:hidden;
}
.player-header {
    padding:13px 16px;
    display:flex;
    justify-content:space-between;
    align-items:center;
}
.close {
    background:#333;
    color:white;
    border:0;
    padding:9px 13px;
    border-radius:6px;
    cursor:pointer;
}
video {
    display:block;
    width:100%;
    aspect-ratio:16/9;
    max-height:72vh;
    background:black;
}
.player-footer {
    display:flex;
    align-items:center;
    gap:10px;
    padding:13px;
    color:#bbb;
    font-size:13px;
}
.player-footer select {
    padding:8px;
    background:#222;
    color:white;
    border:1px solid #444;
    border-radius:6px;
}

/* INTRO */
.intro {
    position:fixed;
    inset:0;
    z-index:999;
    background:#050505;
    display:grid;
    place-items:center;
    animation:hideIntro .5s ease 1.5s forwards;
}
.intro h1 {
    font-size:clamp(30px,8vw,65px);
    font-weight:900;
    letter-spacing:3px;
    animation:glow 1s infinite alternate;
}
.intro span {
    color:#ed1028;
}
@keyframes glow {
    from {opacity:.6;transform:scale(.98)}
    to {opacity:1;transform:scale(1.03)}
}
@keyframes hideIntro {
    to {opacity:0;visibility:hidden;pointer-events:none}
}

@media(max-width:600px) {
    header {
        flex-wrap:wrap;
        padding:14px 4%;
    }
    .logo {font-size:19px}
    .search {
        width:100%;
        max-width:none;
    }
    main {padding:22px 4%}
    .movie-grid {
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:19px 10px;
    }
    .movie-card h3 {font-size:14px}
    .heading h1 {font-size:22px}
}
</style>
</head>

<body>

<!-- TWO SECOND INTRO -->
<div class="intro" id="intro">
    <h1>SIBIL <span>FACTORY</span></h1>
</div>

<header>
    <div class="logo">SIBIL <span>FACTORY</span></div>

    <div class="search">
        <input type="search" id="search"
        placeholder="Search movies...">
    </div>
</header>

<main>
    <div class="heading">
        <h1>Latest Movies</h1>
        <span><?= count($publicMovies) ?> Movies</span>
    </div>

    <section class="movie-grid" id="movieGrid">

    <?php foreach ($displayMovies as $movie): ?>
        <?php
        $id = (string)($movie['id'] ?? '');
        $title = (string)($movie['title'] ?? 'Untitled');
        if (!$id || empty($movie['sources'])) continue;
        ?>

        <article class="movie-card"
            data-title="<?= h(strtolower($title)) ?>"
            onclick="openMovie(<?= json_encode($id) ?>)">

            <div class="thumbnail">
                <div class="play">▶</div>
            </div>

            <h3><?= h($title) ?></h3>
            <small>▶ Watch Movie</small>
        </article>

    <?php endforeach; ?>

    </section>

    <div class="empty" id="empty"
    style="<?= count($publicMovies) ? 'display:none' : '' ?>">
        No movies available yet.
    </div>
</main>

<footer>
    © <?= date('Y') ?> SIBIL FACTORY. All Rights Reserved.
</footer>

<!-- PLAYER -->
<div class="modal" id="modal"
onclick="if(event.target===this)closeMovie()">

    <div class="player-box">

        <div class="player-header">
            <strong id="playerTitle">Movie</strong>
            <button class="close" onclick="closeMovie()">✕</button>
        </div>

        <video id="video" controls playsinline preload="metadata"></video>

        <div class="player-footer">
            <label for="quality">Quality:</label>
            <select id="quality" onchange="changeQuality()"></select>
            <span>Fullscreen available in video controls.</span>
        </div>

    </div>
</div>

<script>
const movieData = <?= json_encode(
    $publicMovies,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?>;

const modal = document.getElementById('modal');
const video = document.getElementById('video');
const quality = document.getElementById('quality');

let activeMovie = null;

function openMovie(id) {

    const movie = movieData[id];

    if (!movie) return;

    activeMovie = movie;

    document.getElementById('playerTitle').textContent =
        movie.title;

    quality.innerHTML = '';

    const keys = Object.keys(movie.sources);

    keys.forEach((q, i) => {
        const option = document.createElement('option');
        option.value = q;
        option.textContent = q;
        quality.appendChild(option);
    });

    modal.classList.add('open');
    document.body.style.overflow = 'hidden';

    setSource(keys[0], 0);
}

function setSource(q, time) {

    const src = activeMovie.sources[q];

    if (!src) return;

    video.pause();
    video.src = src;
    video.load();

    video.addEventListener('loadedmetadata', function restore() {

        video.removeEventListener('loadedmetadata', restore);

        if (Number.isFinite(time)) {
            video.currentTime = time;
        }

        video.play().catch(() => {});
    });
}

function changeQuality() {

    const currentTime = video.currentTime;
    setSource(quality.value, currentTime);
}

function closeMovie() {

    video.pause();
    video.removeAttribute('src');
    video.load();

    modal.classList.remove('open');
    document.body.style.overflow = '';
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeMovie();
});

document.getElementById('search').addEventListener('input', function() {

    const query = this.value.toLowerCase().trim();

    let visible = 0;

    document.querySelectorAll('.movie-card').forEach(card => {

        const match = card.dataset.title.includes(query);

        card.style.display = match ? '' : 'none';

        if (match) visible++;
    });

    document.getElementById('empty').style.display =
        visible ? 'none' : 'block';
});

setTimeout(() => {
    document.getElementById('intro')?.remove();
}, 2100);
</script>

</body>
</html>