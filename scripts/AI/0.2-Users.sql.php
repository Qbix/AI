<?php

/**
 * Cutouts for the pictures people already had. Turned on by "AI": {"image": {"cutoutExisting": true}}.
 * If it is off now, run scripts/AI/cutouts.php APP_DIR --all later.
 */
function AI_0_2_Users_cutouts()
{
	if (!Q_Config::get('AI', 'image', 'cutoutExisting', false)) {
		echo 'AI/image/cutoutExisting is off, not making cutouts for existing icons' . PHP_EOL;
		return;
	}
	print_r(AI_Cutout::existing());
}

AI_0_2_Users_cutouts();
