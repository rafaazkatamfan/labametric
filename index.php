<?php
// index.php — Landing page publik LabaMetric.
// diperbarui: 2026-12-14 — restore landing page yang sebelumnya hilang karena router redirect ke login.
// User yang sudah login tetap melihat landing, dengan tombol "Buka Dashboard".
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$is_logged_in = isset($_SESSION['id_users']) && !empty($_SESSION['id_users']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>LabaMetric | Kelola Keuangan Usaha</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=Google+Sans+Flex:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

<style>

:root{
    --blue:#2563EB;
    --blue-dark:#1745B8;
    --dark:#111820;
    --text:#16181D;
    --soft:#676B74;
    --light:#F3F6FB;
    --white:#FFFFFF;
    --line:#E7EAF0;

    --font:'Google Sans Flex',system-ui,sans-serif;
}

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
}

html{
    scroll-behavior:smooth;
}

body{
    font-family:var(--font);
    color:var(--text);
    background:white;
    line-height:1.5;
    -webkit-font-smoothing:antialiased;
}

a{
    text-decoration:none;
    color:inherit;
}

.container{
    max-width:1180px;
    margin:auto;
    padding:0 32px;
}


/* =========================
   NAVBAR
========================= */

header{
    position:relative;
    z-index:10;
    padding:22px 0;
    background:#fff;
    border-bottom:1px solid var(--line);
}

nav{
    display:flex;
    align-items:center;
    justify-content:space-between;
}

.logo{
    font-size:18px;
    font-weight:700;
    letter-spacing:-.04em;
}

.nav-links{
    display:flex;
    gap:38px;
    margin-left:80px;
}

.nav-links a{
    font-size:14px;
    color:var(--soft);
    transition:.2s;
}

.nav-links a:hover{
    color:var(--text);
}

.nav-actions{
    display:flex;
    align-items:center;
    gap:22px;
}

.nav-signin{
    font-size:14px;
    color:var(--soft);
    transition:.2s;
}

.nav-signin:hover{
    color:var(--text);
}

.nav-cta{
    padding:10px 20px;
    background:var(--blue);
    color:white;
    border-radius:30px;
    font-size:14px;
    font-weight:500;
    transition:.2s;
}

.nav-cta:hover{
    background:var(--blue-dark);
}


/* =========================
   HERO
========================= */

.hero{
    min-height:720px;
    display:flex;
    align-items:center;
    padding-top:80px;
    padding-bottom:100px;
}

.hero-content{
    max-width:800px;
}

.eyebrow{
    font-size:14px;
    color:var(--soft);
    margin-bottom:25px;
}

.hero h1{
    font-size:clamp(52px,7vw,100px);
    line-height:1.02;
    letter-spacing:-.055em;
    font-weight:700;
}

.hero h1 span{
    font-weight:300;
    color:var(--soft);
}

.hero-desc{
    max-width:500px;
    margin-top:32px;
    font-size:16px;
    color:var(--soft);
    line-height:1.7;
}

.hero-actions{
    display:flex;
    align-items:center;
    gap:28px;
    margin-top:38px;
}

.btn{
    display:inline-block;
    padding:14px 25px;
    background:var(--blue);
    color:white;
    border-radius:30px;
    font-size:14px;
    font-weight:500;
    transition:.2s;
}

.btn:hover{
    transform:translateY(-2px);
    background:var(--blue-dark);
}

.link-arrow{
    font-size:14px;
    color:var(--soft);
    border-bottom:1px solid #d8dbe1;
    padding-bottom:3px;
}

.link-arrow:hover{
    color:var(--text);
}


/* =========================
   ABOUT
========================= */

.about{
    background:var(--light);
    padding:100px 0;
}

.about-box{
    display:grid;
    grid-template-columns:1fr 1fr;
    background:#fff;
    border-radius:32px;
    overflow:hidden;
    min-height:500px;
}


/* GAMBAR CUSTOM */

.about-image{
    width:100%;
    min-height:500px;
    overflow:hidden;
    background:#E9EEF7;
}

.about-image img{
    width:100%;
    height:100%;
    min-height:500px;
    display:block;
    object-fit:cover;
    object-position:center;
    transition:transform .4s ease;
}

.about-image:hover img{
    transform:scale(1.03);
}


/* TEKS ABOUT */

.about-content{
    padding:65px;
    display:flex;
    flex-direction:column;
    justify-content:center;
}

.about-label{
    font-size:13px;
    color:var(--blue);
    font-weight:600;
    margin-bottom:15px;
}

.about-content h3{
    font-size:clamp(36px,4vw,52px);
    line-height:1.08;
    letter-spacing:-.045em;
    margin-bottom:25px;
    max-width:500px;
}

.about-content p{
    font-size:16px;
    color:var(--soft);
    line-height:1.75;
    max-width:500px;
}


/* =========================
   FEATURES
========================= */

.features{
    background:var(--dark);
    padding-top:110px;
    overflow:hidden;
}

.features-heading{
    text-align:center;
    color:white;
    max-width:700px;
    margin:auto;
}

.features-heading .small{
    font-size:13px;
    color:#8d98a8;
    margin-bottom:15px;
}

.features-heading h2{
    font-size:clamp(35px,5vw,55px);
    letter-spacing:-.045em;
    line-height:1.05;
}

.features-heading p{
    margin-top:20px;
    color:#9da6b4;
    font-size:15px;
}


/* WHITE CURVE */

.features-white{
    margin-top:120px;
    background:white;
    border-radius:70px 70px 0 0;
    padding:110px 32px 100px;
}

.features-grid{
    max-width:1100px;
    margin:auto;

    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:45px;
}


/* ANIMASI */

.feature-card{
    opacity:0;
    transform:translateY(45px);

    transition:
        opacity .7s ease,
        transform .7s ease;
}

.feature-card.show{
    opacity:1;
    transform:translateY(0);
}


/* JUDUL FITUR */

.feature-title{
    font-size:19px;
    font-weight:700;
    margin-bottom:10px;
}

.feature-desc{
    font-size:14px;
    color:var(--soft);
    line-height:1.65;
    max-width:230px;
}


/* =========================
   TESTIMONIAL
========================= */

.testimonial{
    background:var(--light);
    padding:120px 0;
}

.testimonial-inner{
    max-width:800px;
}

.quote-label{
    color:var(--blue);
    font-size:13px;
    font-weight:600;
    margin-bottom:20px;
}

blockquote{
    font-size:clamp(27px,4vw,45px);
    line-height:1.25;
    letter-spacing:-.035em;
}

.testimonial-author{
    margin-top:28px;
    color:var(--soft);
    font-size:14px;
}


/* =========================
   CTA
========================= */

.cta{
    padding:130px 0;
    text-align:center;
}

.cta h2{
    max-width:650px;
    margin:auto;
    font-size:clamp(38px,5vw,60px);
    line-height:1.05;
    letter-spacing:-.045em;
}

.cta p{
    color:var(--soft);
    margin:25px auto 35px;
    max-width:450px;
    font-size:15px;
}


/* =========================
   FOOTER
========================= */

footer{
    border-top:1px solid var(--line);
    padding:40px 0;
}

.footer-row{
    display:flex;
    justify-content:space-between;
    align-items:center;
}

.footer-tagline{
    font-size:14px;
    color:var(--soft);
}

.footer-links{
    display:flex;
    gap:28px;
    font-size:13px;
    color:#9ba0aa;
}

.footer-links a:hover{
    color:var(--text);
}


/* =========================
   RESPONSIVE
========================= */

@media(max-width:900px){

    .nav-links{
        display:none;
    }

    .hero{
        min-height:auto;
        padding:90px 0;
    }

    .about-box{
        grid-template-columns:1fr;
    }

    .about-image{
        min-height:400px;
    }

    .about-image img{
        min-height:400px;
    }

    .about-content{
        padding:45px;
    }

    .features-grid{
        grid-template-columns:repeat(2,1fr);
        gap:60px 40px;
    }

}

@media(max-width:600px){

    .container{
        padding:0 20px;
    }

    .hero h1{
        font-size:52px;
    }

    .hero-actions{
        align-items:flex-start;
        flex-direction:column;
        gap:18px;
    }

    .about{
        padding:60px 0;
    }

    .about-image{
        min-height:300px;
    }

    .about-image img{
        min-height:300px;
    }

    .about-content{
        padding:35px 28px;
    }

    .about-content h3{
        font-size:34px;
    }

    .features{
        padding-top:75px;
    }

    .features-white{
        margin-top:80px;
        border-radius:45px 45px 0 0;
        padding:80px 25px;
    }

    .features-grid{
        grid-template-columns:1fr;
        gap:55px;
    }

    .testimonial{
        padding:80px 0;
    }

    .footer-row{
        flex-direction:column;
        align-items:flex-start;
        gap:20px;
    }

}


/* =========================
   REDUCED MOTION
========================= */

@media(prefers-reduced-motion:reduce){

    *{
        scroll-behavior:auto !important;
        transition:none !important;
    }

    .feature-card{
        opacity:1 !important;
        transform:none !important;
    }

}

</style>
</head>


<body>


<!-- =========================
     NAVBAR
========================= -->

<header>

<nav class="container">

    <div class="logo">
        LabaMetric
    </div>

    <div class="nav-links">

        <a href="#tentang">
            Tentang
        </a>

        <a href="#produk">
            Fitur
        </a>

        <a href="#kutipan">
            Cerita
        </a>

    </div>

    <div class="nav-actions">

        <?php if ($is_logged_in): ?>
            <a href="pages/dashboard.php" class="nav-cta">
                Buka Dashboard
            </a>
        <?php else: ?>
            <a href="pages/login.php" class="nav-signin">
                Masuk
            </a>

            <a href="pages/register.php" class="nav-cta">
                Daftar
            </a>
        <?php endif; ?>

    </div>

</nav>

</header>



<main>


<!-- =========================
     HERO
========================= -->

<section class="hero container">

    <div class="hero-content">

        <div class="eyebrow">
            Buat pemilik usaha yang ingin lebih rapi mengatur keuangan
        </div>

        <h1>
            Kelola usaha,
            <br>
            <span>tahu ke mana uang pergi.</span>
        </h1>

        <p class="hero-desc">
            LabaMetric membantu kamu mencatat pemasukan,
            pengeluaran, dan melihat laba usaha tanpa harus
            ribet menghitung semuanya sendiri.
        </p>

        <div class="hero-actions">

            <?php if ($is_logged_in): ?>
                <a href="pages/dashboard.php" class="btn">
                    Buka Dashboard
                </a>
            <?php else: ?>
                <a href="pages/register.php" class="btn">
                    Mulai Kelola Usaha
                </a>
            <?php endif; ?>

            <a href="#tentang" class="link-arrow">
                Tentang Kami
            </a>

        </div>

    </div>

</section>



<!-- =========================
     ABOUT
========================= -->

<section class="about" id="tentang">

<div class="container">

    <div class="about-box">


        <!--
        ==============================
        GAMBAR CUSTOM
        ==============================

        Ganti assets/menara.png dengan nama
        file gambar yang kamu mau.

        Contoh:
        foto-toko.jpg
        usaha.png
        dashboard.jpg

        Pastikan file ada di folder assets/
        -->

        <div class="about-image">

            <img src="assets/menara.png" alt="LabaMetric">

        </div>


        <!-- TEKS ABOUT -->

        <div class="about-content">

            <div class="about-label">
                TENTANG LABAMETRIC
            </div>

            <h3>
                Biar urusan keuangan
                jadi lebih gampang.
            </h3>

            <p>
                LabaMetric membantu kamu mencatat pemasukan
                dan pengeluaran usaha dalam satu tempat.
                Dari situ, kamu bisa melihat berapa uang
                yang masuk, keluar, dan berapa laba yang didapat.
            </p>

        </div>


    </div>

</div>

</section>



<!-- =========================
     FEATURES
========================= -->

<section class="features" id="produk">

    <div class="features-heading">

        <div class="small">
            FITUR LABAMETRIC
        </div>

        <h2>
            Fitur LabaMetric
        </h2>

        <p>
            Bantu kamu mencatat dan melihat keuangan usaha
            dengan lebih mudah.
        </p>

    </div>


    <div class="features-white">

        <div class="features-grid">


            <!-- FITUR 1 -->

            <div class="feature-card">

                <div class="feature-title">
                    Pemasukan & Pengeluaran
                </div>

                <div class="feature-desc">
                    Catat uang masuk dan keluar
                    setiap hari.
                </div>

            </div>



            <!-- FITUR 2 -->

            <div class="feature-card">

                <div class="feature-title">
                    Laba Usaha
                </div>

                <div class="feature-desc">
                    Lihat berapa hasil yang kamu dapat
                    dari usaha.
                </div>

            </div>



            <!-- FITUR 3 -->

            <div class="feature-card">

                <div class="feature-title">
                    Riwayat Transaksi
                </div>

                <div class="feature-desc">
                    Cek kembali semua transaksi
                    yang sudah dicatat.
                </div>

            </div>



            <!-- FITUR 4 -->

            <div class="feature-card">

                <div class="feature-title">
                    Laporan Keuangan
                </div>

                <div class="feature-desc">
                    Lihat ringkasan pemasukan,
                    pengeluaran, dan laba usaha.
                </div>

            </div>


        </div>

    </div>

</section>



<!-- =========================
     TESTIMONIAL
========================= -->

<section class="testimonial" id="kutipan">

<div class="container testimonial-inner">

    <div class="quote-label">
        CERITA PENGGUNA
    </div>

    <blockquote>
        “Sekarang saya bisa lihat pemasukan,
        pengeluaran, dan laba usaha tanpa
        harus hitung satu-satu lagi.”
    </blockquote>

    <div class="testimonial-author">
        Prof. Dr. Rafatamvan
    </div>

</div>

</section>



<!-- =========================
     CTA
========================= -->

<section class="cta container">

    <h2>
        Mulai lebih paham
        kondisi usaha kamu.
    </h2>

    <p>
        Catat transaksi, lihat hasilnya,
        dan kelola usaha dengan lebih tenang.
    </p>

    <?php if ($is_logged_in): ?>
        <a href="pages/dashboard.php" class="btn">
            Buka Dashboard
        </a>
    <?php else: ?>
        <a href="pages/register.php" class="btn">
            Mulai Sekarang
        </a>
    <?php endif; ?>

</section>



</main>



<!-- =========================
     FOOTER
========================= -->

<footer>

<div class="container footer-row">

    <div class="footer-tagline">
        © 2026 LabaMetric
    </div>

    <div class="footer-links">

        <a href="#">
            Privasi
        </a>

        <a href="#">
            Syarat
        </a>

        <a href="#">
            Kontak
        </a>

    </div>

</div>

</footer>



<!-- =========================
     SCROLL ANIMATION
========================= -->

<script>

const cards = document.querySelectorAll(".feature-card");

const observer = new IntersectionObserver(

    function(entries){

        entries.forEach(function(entry){

            if(entry.isIntersecting){

                entry.target.classList.add("show");

                observer.unobserve(entry.target);

            }

        });

    },

    {
        threshold:0.15
    }

);


cards.forEach(function(card, index){

    card.style.transitionDelay = `${index * 0.12}s`;

    observer.observe(card);

});

</script>


</body>
</html>
