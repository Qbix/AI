<?php

/**
 * What a webhook answers with. Our own Node asks for the "data" slot and reads it as JSON.
 * @module AI
 */
function AI_webhook_response_data()
{
	return true;
}
