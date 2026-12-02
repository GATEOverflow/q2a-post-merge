<?php

class qa_html_theme_layer extends qa_html_theme_base
{
	//This function handle the action once the merging form submitted
    function doctype()
    {
		if(qa_get_logged_in_level() >= QA_USER_LEVEL_MODERATOR && (qa_post_text('copy_question_process') || qa_post_text('merge_question_process') || qa_post_text('link_question_process'))){
			$from_postid = (int)qa_post_text('merge_from');
			$to_postid = (int)qa_post_text('merge_to');
			$from_site_prefix = qa_post_text('merge_from_site');
			$to_site_prefix = qa_post_text('merge_to_site');
			$is_from_blog = (int)qa_post_text('is_from_blog');
			$is_to_blog = (int)qa_post_text('is_to_blog');
			$force_source_title = isset($_POST['force_source_title']);
            $force_source_tags = isset($_POST['force_source_tags']);
			$action = null;

			// Validate site prefixes against known network sites
			if (!qa_validate_site_prefix($from_site_prefix) || !qa_validate_site_prefix($to_site_prefix)) {
				$this->content['error'] = 'Invalid site prefix.';
				qa_html_theme_base::doctype();
				return;
			}
			 	
			if(qa_post_text('copy_question_process')){
				$action="copy";
			}
			else if(qa_post_text('link_question_process')){
				$action="redirect";
			}
			else if(qa_post_text('merge_question_process')){
				$action="merge";
			}		
			/*error_log("from site : ".$from_site_prefix." - ".
				"from is blog : ".$is_from_blog." - ".
				"from post id : ".$from_postid." - ".
				"to site : ".$to_site_prefix." - ".
				"to is blog : ".$is_to_blog." - ".
				"to post id : ".$to_postid." - ".
				"force_source_tags : ".$force_source_tags." - ".
				"force_source_title : ".$force_source_title." - ".
				"action : ".$action
				);*/			
			if($action === "copy" || $action === "merge"){
				// Call updated merge function with all required parameters
				$operation = qa_copy_or_merge($from_postid, $to_postid, $from_site_prefix, $to_site_prefix, $force_source_title, $force_source_tags, $action);
			}
			if($action === "merge" || ($action === "redirect" && $operation === true ) )
			{
				if($operation === true)
					$operation = delete_and_redirect_linking($from_postid, $to_postid, $from_site_prefix, $to_site_prefix, $is_from_blog, $is_to_blog);
			}

            if ($operation === true && $action != "copy") {
				// Redirect using unified helper
				$baseUrl = qa_network_site_url($to_site_prefix);
				if($is_to_blog){
					$baseUrl = $baseUrl."/blog";
				}
				//error_log("base url = ".$baseUrl);
				
				// Build full URL and redirect
				qa_redirect_raw($baseUrl . "/".qa_q_request($to_postid, null) . '?merged=' . $from_postid);

            }
			else if ($operation === true && $action === "copy") {
				$this->content['success'] = 'Copy completed successfully!';
			}
			else {
                $this->content['error'] = "Error merging posts.";
            }
        }

        qa_html_theme_base::doctype();
    }

	//This function check when to display the merging form.

	function q_view_clear()
	{
		qa_html_theme_base::q_view_clear();

		if (qa_get_logged_in_level() < QA_USER_LEVEL_MODERATOR) {
			return;
		}

		$closed = (@$this->content['q_view']['raw']['closedbyid'] !== null);
		$merge_to_postid = '';
		$target_prefix = QA_MYSQL_TABLE_PREFIX;

		if ($closed) {
			$closedbyid = $this->content['q_view']['raw']['closedbyid'];
			$targetTable = "{$target_prefix}posts";
			
			$is_from_blog = ($this->content['q_view']['raw']['type'] === 'B');
			if($is_from_blog)
				$targetTable = "{$target_prefix}blogs";


			// 1. Check if same-site duplicate
			$duplicate = qa_db_read_one_assoc(
				qa_db_query_sub(
					"SELECT postid, title, type FROM {$targetTable} WHERE postid = #",
					$closedbyid
				),
				true
			);

			if ($duplicate && $duplicate['type'] === 'Q') {
				$merge_to_postid = $duplicate['postid'];
				$target_prefix = QA_MYSQL_TABLE_PREFIX;
				$is_to_blog = 0;
			}
			// 2. If not same-site duplicate, check cross-site note
			else {
				$details = $this->content['q_view']['closed']["content"] ?? '';
				if ($details) {
					foreach (qa_network_sites_list() as $site) {
						$siteUrl = $site['url'];
						if (strpos($details, $siteUrl) === 0) {
							// Normal Q
							if (preg_match('#' . preg_quote($siteUrl, '#') . '/([0-9]+)/?#', $details, $matches)) {
								$merge_to_postid = (int)$matches[1];
								$target_prefix = $site['prefix'];
								$is_to_blog = 0;
								break;
							}
							// Blog Q
							elseif (preg_match('#' . preg_quote($siteUrl, '#') . '/blog/([0-9]+)/?#', $details, $matches)) {
								$merge_to_postid = (int)$matches[1];
								$target_prefix = $site['prefix'];
								$is_to_blog = 1;
								break;
							}
						}
					}
				}
			}

			if ($merge_to_postid) {
				$this->output('<style>
#mergeDup{--md-bg:#fff;--md-fg:#1f2937;--md-muted:#6b7280;--md-border:#e5e7eb;--md-input:#f9fafb;--md-accent:#b91c1c;--md-accent-bg:#fef2f2;
	margin:14px 0 0;padding:16px 18px;background:var(--md-bg);color:var(--md-fg);border:1px solid var(--md-border);border-left:4px solid var(--md-accent);border-radius:10px;box-shadow:0 1px 3px rgba(0,0,0,.06);}
html[data-theme="dark"] #mergeDup{--md-bg:#1c1c24;--md-fg:#e5e7eb;--md-muted:#9ca3af;--md-border:#33333f;--md-input:#121218;--md-accent:#f87171;--md-accent-bg:#2a1a1c;
	background:var(--md-bg);border:1px solid var(--md-border);border-left:4px solid var(--md-accent);}
#mergeDup .md-head{display:flex;align-items:center;gap:8px;margin:0 0 12px;}
#mergeDup .md-head h3{margin:0;font-size:1.05em;}
#mergeDup .md-badge{font-size:.75em;padding:2px 8px;border-radius:999px;background:var(--md-accent-bg);color:var(--md-accent);}
#mergeDup .md-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:12px;}
#mergeDup label.md-field{display:flex;flex-direction:column;gap:4px;font-size:.82em;color:var(--md-muted);}
#mergeDup .md-field input,#mergeDup .md-field select{font-size:1.1em;padding:7px 10px;border:1px solid var(--md-border);border-radius:6px;background:var(--md-input);color:var(--md-fg);width:100%;box-sizing:border-box;}
#mergeDup .md-field input:focus,#mergeDup .md-field select:focus{outline:2px solid var(--md-accent);outline-offset:-1px;}
#mergeDup .md-checks{display:flex;flex-wrap:wrap;gap:8px 20px;margin-bottom:14px;font-size:.88em;}
#mergeDup .md-checks label{display:flex;align-items:center;gap:6px;cursor:pointer;}
#mergeDup .md-actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;}
#mergeDup .md-btn{padding:8px 14px;border-radius:6px;border:1px solid var(--md-border);background:var(--md-input);color:var(--md-fg);font-size:.88em;font-weight:500;cursor:pointer;}
#mergeDup .md-btn:hover{border-color:var(--md-accent);}
#mergeDup .md-btn-primary{background:var(--md-accent);border-color:var(--md-accent);color:#fff;}
html[data-theme="dark"] #mergeDup .md-btn-primary{color:#1c1c24;}
#mergeDup .md-btn-primary:hover{filter:brightness(1.08);}
</style>');
				$this->output('<div id="mergeDup"><div class="md-head"><h3>Merge duplicate</h3><span class="md-badge">moderator</span></div>');

				// Build site dropdown dynamically
				$site_options = '';
				foreach (qa_network_sites_list() as $site) {
					$selected = ($site['prefix'] === $target_prefix) ? ' selected' : '';
					$site_options .= '<option value="' . qa_html($site['prefix']) . '"' . $selected . '>' . qa_html($site['title']) . '</option>';
				}

				// From-side details
				$from_site = QA_MYSQL_TABLE_PREFIX;
				$is_from_blog = ($this->content['q_view']['raw']['type'] === 'B');
				
				// To-side details (already computed)
				$to_site = $target_prefix;

/*  				error_log("from site : ".$from_site);
				error_log("from is blog : ".$is_from_blog);
				error_log("from post id : ".$this->content['q_view']['raw']['postid']);
				error_log("to site : ".$to_site);
				error_log("to is blog : ".$is_to_blog);
				error_log("to post id : ".$merge_to_postid); */ 


				// Decide buttons			
				$buttons = [];

				if (!$is_from_blog && !$is_to_blog) {
					// Q → Q
					$buttons[] = '<button name="copy_question_process" value="1" type="submit" class="md-btn" title="Copy the answers and comments to the target question; keep this question">Copy children</button>';
					$buttons[] = '<button name="link_question_process" value="1" type="submit" class="md-btn" title="Keep both posts; this question redirects to the target">Only redirect</button>';
					$buttons[] = '<button name="merge_question_process" value="1" type="submit" class="md-btn md-btn-primary" title="Move answers and comments to the target and redirect this question there">Merge &amp; redirect</button>';
				} else {
					// At least one is a blog → only link
					$buttons[] = '<button name="link_question_process" value="1" type="submit" class="md-btn md-btn-primary" title="Keep both posts; this one redirects to the target">Only redirect</button>';
				}


				// Output merge form
				$this->output('
					<form method="post">
						<input type="hidden" name="is_to_blog" id="is_to_blog" value="' . qa_html($is_to_blog) . '">
						<input type="hidden" name="is_from_blog" id="is_from_blog" value="' . qa_html($is_from_blog) . '">
						<input type="hidden" name="merge_from_site" id="merge_from_site" value="' . qa_html($from_site) . '">
						<div class="md-grid">
							<label class="md-field">From post
								<input name="merge_from" id="merge_from" type="text" inputmode="numeric" value="' . qa_html($this->content['q_view']['raw']['postid']) . '">
							</label>
							<label class="md-field">To post
								<input name="merge_to" id="merge_to" type="text" inputmode="numeric" value="' . qa_html($merge_to_postid) . '">
							</label>
							<label class="md-field">Target site
								<select name="merge_to_site" id="merge_to_site">' . $site_options . '</select>
							</label>
						</div>' . (
			(!$is_from_blog && !$is_to_blog) ? '
						<div class="md-checks">
							<label><input name="force_source_title" type="checkbox" value="1"> Use this post\'s title</label>
							<label><input name="force_source_tags" type="checkbox" value="1"> Use this post\'s tags</label>
						</div>' : ''
		) . '
						<div class="md-actions">' . implode('', $buttons) . '</div>
					</form>
				</div>');
			}
		}
	}
}

/* Omit PHP closing tag to avoid accidental output */
