<?php /* Template Name: Privacy Page Template */ ?>

<?php get_header(); ?>

<div class="main-mid page-privacy-terms">
    <div class="_maxwrap small">

        <?php while (have_posts()) : the_post();
            // raw (unformatted) — the content is complete HTML ported verbatim from
            // the live site; the_content filters would texturize quotes and diverge
            $mainContent = get_field('main_content', false, false);
            $pdfUrl      = get_field('download_pdf_link');
        ?>

            <div class="privacy-wrap">

                <h1 class="_maintxt"><?php the_title(); ?></h1>

                <div class="column main-text">

                    <?php if ($pdfUrl) : ?>
                        <div class="download-wrap">
                            <i class="lni lni-download-1"></i>
                            <a href="<?php echo esc_url($pdfUrl); ?>" target="_blank" rel="noopener">Download</a>
                        </div>
                    <?php endif; ?>

                    <?php echo $mainContent; ?>

                </div>

            </div>

        <?php endwhile; ?>

    </div>
</div>

<?php get_footer(); ?>
