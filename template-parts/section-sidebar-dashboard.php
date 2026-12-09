<?php
// Staff dashboard sidebar (pattern from lote4kids section-sidebar-dashboard.php).
// Key Links are driven by the ACF fields on the Staff Access page — each link
// only renders once it has been configured in the CMS.
$staffPageID = ebo_getStaffAccessPageID();
$user        = wp_get_current_user();

// WP user -> mapped library (ID or object depending on ACF return format)
$lib   = get_field('library', 'user_' . $user->ID);
$libId = is_object($lib) ? (int) $lib->ID : (int) $lib;

/* AU/US split for the promotion kits and the MARC records -- see
   ebo_usesAUCollateral() for which regions land on which set. Resolved to
   field NAMES once here rather than branched at each use site, because the
   two groups suffix differently: the kits take "_us" on the end of each
   field, while the MARC records are a separate "marc_records_us_" group.
   Everything else on this sidebar has a single version and is untouched. */
$useAUKit     = ebo_usesAUCollateral($libId);
$fSchoolLink  = $useAUKit ? 'school_promotions_kit_link'   : 'school_promotions_kit_link_us';
$fSchoolLabel = $useAUKit ? 'school_promotions_kit_label'  : 'school_promotions_kit_label_us';
$fLibLink     = $useAUKit ? 'library_promotions_kit_link'  : 'library_promotions_kit_link_us';
$fLibLabel    = $useAUKit ? 'library_promotions_kit_label' : 'library_promotions_kit_label_us';
$fMarcRows    = $useAUKit ? 'marc_records_records'         : 'marc_records_us_records';
$fMarcLabel   = $useAUKit ? 'marc_records_label'           : 'marc_records_us_label';
$fMarcHeader  = $useAUKit ? 'marc_records_popup_header'    : 'marc_records_us_popup_header';
?>

<div class='sidebar dashboard'>

	<div>

		<div class='logged-in-details'>
			<div class='label'>Staff Details</div>
			<div class='details'>
				<div class='item'>
					<i class="lni lni-user-4"></i>
					<?php echo esc_html($user->user_login); ?>
				</div>
				<div class='item'>
					<i class="lni lni-buildings-1"></i>
					<?php if (current_user_can('administrator')) : ?>
						Administrator
					<?php else : ?>
						<?php echo esc_html(get_the_title($libId)); ?>
					<?php endif; ?>
				</div>
				<div class='item'>
					<a href='<?php echo esc_url(home_url('/?member-and-staff-logout')); ?>'>
						<i class="lni lni-power-button"></i>
						Logout
					</a>
				</div>
			</div>
		</div>

		<h3>Key Links</h3>

		<ul class='links'>

			<li>
				<!-- Disabled until the report iframe fires its onload (see single-library.php's
				     eboEnableExportPdfButton()) -- exporting before the report has finished
				     loading would open a blank/partial PDF. -->
				<a class='_btn is-disabled' id='export-pdf-report-btn' href='javascript:void(0);' aria-disabled='true' onclick='if(this.classList.contains("is-disabled")){return false;}printDashboardReport()'>
					Export PDF Report
				</a>
			</li>

			<?php if (get_field('self_service_form', $staffPageID)) : ?>
				<li>
					<a class='_btn btn-self-service' href='javascript:void(0);'>
						<?php echo esc_html(get_field('self_service_label', $staffPageID)); ?>
					</a>
				</li>
			<?php endif; ?>

			<?php if (get_field($fSchoolLink, $staffPageID)) : ?>
				<li>
					<a class='_btn' target='_blank' href='<?php echo esc_url(get_field($fSchoolLink, $staffPageID)); ?>'>
						<?php echo esc_html(get_field($fSchoolLabel, $staffPageID)); ?>
					</a>
				</li>
			<?php endif; ?>

			<?php if (get_field($fLibLink, $staffPageID)) : ?>
				<li>
					<a class='_btn' target='_blank' href='<?php echo esc_url(get_field($fLibLink, $staffPageID)); ?>'>
						<?php echo esc_html(get_field($fLibLabel, $staffPageID)); ?>
					</a>
				</li>
			<?php endif; ?>

			<?php if (have_rows($fMarcRows, $staffPageID)) : ?>
				<li>
					<a class='_btn btn-marc' href='javascript:void(0);'>
						<?php echo esc_html(get_field($fMarcLabel, $staffPageID)); ?>
					</a>
					<div class='embed__overlay marc'>
						<div class='embed__wrap'>
							<div class='embed__wrap__inner'>
								<div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
								<div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
								<a class='embed__close'><i class="lni lni-xmark"></i></a>
								<div class='embed__title'>
									<?php echo get_field($fMarcHeader, $staffPageID); ?>
								</div>
								<div class='embed__content'>
									<table class='marc-records-table'>
										<tr>
											<th>Release Title</th>
											<th>Release Date</th>
											<th>Link for download</th>
										</tr>
										<?php while (have_rows($fMarcRows, $staffPageID)) : the_row(); ?>
											<tr>
												<td><?php the_sub_field('release_title'); ?></td>
												<td><?php the_sub_field('release_date'); ?></td>
												<td align='center'><a href='<?php the_sub_field('download_link'); ?>'>Download</a></td>
											</tr>
										<?php endwhile; ?>
									</table>
								</div>
							</div>
						</div>
					</div>
				</li>
			<?php endif; ?>

			<?php if (get_field('portal_user_guide_link', $staffPageID)) : ?>
				<li>
					<a class='_btn' target='_blank' href='<?php echo esc_url(get_field('portal_user_guide_link', $staffPageID)); ?>'>
						<?php echo esc_html(get_field('portal_user_guide_label', $staffPageID)); ?>
					</a>
				</li>
			<?php endif; ?>

			<?php if (get_field('firewall_whitelisting_guide_link', $staffPageID)) : ?>
				<li>
					<a class='_btn' target='_blank' href='<?php echo esc_url(get_field('firewall_whitelisting_guide_link', $staffPageID)); ?>'>
						<?php echo esc_html(get_field('firewall_whitelisting_guide_label', $staffPageID)); ?>
					</a>
				</li>
			<?php endif; ?>

			<?php if (get_field('subscription_terms_link', $staffPageID)) : ?>
				<li>
					<a class='_btn' target='_blank' href='<?php echo esc_url(get_field('subscription_terms_link', $staffPageID)); ?>'>
						<?php echo esc_html(get_field('subscription_terms_label', $staffPageID)); ?>
					</a>
				</li>
			<?php endif; ?>

		</ul>

	</div>

	<?php if (get_field('feedback_form', $staffPageID)) : ?>
		<div class='side-content'>
			<h4>What would you like to see on <em>Era Books Online</em></h4>
			<?php echo do_shortcode('[wpforms id="' . esc_attr(get_field('feedback_form', $staffPageID)) . '" title="false"]'); ?>
		</div>
	<?php endif; ?>

</div>
