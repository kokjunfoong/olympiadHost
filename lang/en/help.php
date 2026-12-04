<?php

/*
 * Help texts shown by <x-help key="page.item" />. Each entry is one or two
 * plain sentences and names the permission the action needs (see
 * App\Support\Permissions). Kept accurate to the controllers so it can also
 * serve as the knowledge source for a help chat.
 */

return [
    'dashboard' => [
        'translation_status' => 'Shows for each delegation\'s translation how many sections it has marked final. Shown with the manage-exam permission.',
        'view_section' => 'Opens the section and lists its questions. Any signed-in user with the view permission can open it.',
        'delete_section' => 'Deletes the section together with all its questions, their comments and their translations; this cannot be undone. The button is shown with the manage-exam permission, but the action itself requires set-questions (host and admin have both).',
        'create_section' => 'Opens the form to add a new section (an exam paper group). The button is shown with the manage-exam permission, but the page itself requires set-questions.',
        'edit_header' => 'Edits the text and image printed at the top of the downloadable section PDFs. The button is shown with the manage-exam permission, but the page itself requires set-questions.',
        'edit_footer' => 'Edits the text and image printed at the bottom of the downloadable section PDFs. The button is shown with the manage-exam permission, but the page itself requires set-questions.',
        'all_students' => 'Lists every student with their delegation and serial number. The button is shown with the manage-exam permission.',
        'all_delegations' => 'Lists the delegations (countries or teams) and lets you add or remove them. Needs the manage-exam permission.',
        'manage_users' => 'Opens the user list where accounts are created, deleted and given grants. Needs the manage-users permission.',
        'ai_settings' => 'Opens the AI provider and model settings for the translation, critique, comment grouping and help chat features. Needs the manage-users permission.',
    ],

    'questions' => [
        'create_question' => 'Adds a new question to this section; you then write its content in the editor. Needs the set-questions permission, otherwise the page answers 403.',
        'edit_question' => 'Opens the question editor where you can change the title and content and generate the PDF. Saving needs the set-questions permission.',
        'view_question' => 'Opens the question read-only. You see this instead of the edit button when you do not have the set-questions permission.',
        'delete_question' => 'Deletes the question with its comments and all its translations, and records the deletion in its history. Needs the set-questions permission.',
        'new_title' => 'A short name for the question, up to 255 characters. It is shown in every list and in the generated PDF.',
        'new_description' => 'A one-line summary shown in the question lists. The full text is written later in the editor.',
        'max_marks' => 'The most points this question is worth. Optional; AI suggested marks are never above it, and the marking table shows it. Saved together with the title; needs the set-questions permission.',
        'update_title' => 'Saves the new title only; the content is saved separately. Needs the set-questions permission.',
        'save_content' => 'Saves the question text and adds an entry with the old and new text to the question history. Needs the set-questions permission.',
        'generate_pdf' => 'Builds the question PDF from the saved content and shows it in the preview on this page. Save the content first, because the PDF uses what is stored.',
        'history' => 'Shows every creation, update and deletion of this question with who did it and what changed.',
        'log_operation' => 'What happened: creation, update or deletion.',
    ],

    'translation' => [
        'final_state' => 'A translation of a section is a draft until its delegation marks it final. A final translation is read-only and its PDFs are marked FINAL.',
        'finalise' => 'Marks this delegation\'s translation of the section final: it becomes read-only and the section PDFs are marked FINAL. Needs the translate permission on the delegation.',
        'reopen' => 'Makes a final translation editable again and removes its stored PDFs, which would still say FINAL. Only the host (manage-exam) or the delegation leader can do it.',
        'final_readonly' => 'Final translations cannot be edited, replaced by an AI translation or deleted until they are reopened.',
        'delegation' => 'The delegation that owns this translation. You only see translations of delegations you are a member of, unless you have a global translate grant.',
        'view_sections' => 'Lists the exam sections so you can open a section and see its questions with their translation status.',
        'create_translation' => 'Opens the form to add a new language for a delegation. Needs the manage-exam permission.',
        'new_language' => 'The name of the language, for example French. One delegation can have several languages.',
        'new_delegation' => 'The delegation that will own and edit this translation.',
        'status' => 'Translated means a translation record exists for this question and language, even if its text is still empty. Untranslated means none was started yet.',
        'start_translation' => 'Starts an empty translation of this question in this language. Needs the translate permission on the delegation.',
        'update_translation' => 'Opens the translation editor for this question. Needs the translate permission on the delegation.',
        'delete_translation' => 'Deletes this translation of the question, including its text. Needs the translate permission on the delegation.',
        'save' => 'Saves your translation text. Nothing is stored until you press this. Needs the translate permission on the delegation.',
        'ai_generate' => 'Asks the AI for a fresh draft translation of the original question and shows it next to your current text with a critique, so you can accept or reject it. Only shown when the translation AI feature is switched on; needs the translate permission on the delegation.',
        'compare' => 'Runs the same draft translation on two or three approved AI models and shows the results side by side with time, tokens and cost. Each model costs one call, so there is a daily limit; needs the translate permission on the delegation.',
        'compare_models' => 'Only models the host approved for translation are listed. Use this one loads that output into the editor; nothing is saved until you press Save Translation.',
        'generate_pdf' => 'Builds a PDF of your saved translation and shows it below the editor. Save first, because the PDF uses the stored text.',
        'accept_changes' => 'Replaces your current translation with the AI draft and saves it. Needs the translate permission on the delegation.',
        'reject_changes' => 'Throws the AI draft away and returns to the editor with your translation unchanged.',
        'critique' => 'An AI review comparing the AI draft with your current translation. It is advice only and can be wrong, so check it yourself.',
        'glossary_open' => 'Opens the physics glossary for one language, so the same source term is translated the same way across a paper. Anyone who can view that language can read it.',
        'glossary_site' => 'A site-wide term applies to every delegation in that language. Adding, changing or deleting it needs the manage-exam permission on every delegation (host or admin).',
        'glossary_delegation' => 'A term for one delegation is used instead of the site-wide term for the same source term. Needs the translate permission on that delegation.',
        'glossary_import' => 'Adds or updates terms from a CSV file with the columns english_term, translated_term and note. At most 200 rows and 256 KB; an empty term refuses the whole file. Needs the same permission as adding a term here.',
        'glossary_export' => 'Downloads the glossary you can see for this language. A cell that a spreadsheet could run as a formula gets a leading apostrophe.',
    ],

    'voting' => [
        'created_by' => 'The user who created the poll.',
        'closes_by' => 'When the poll stops accepting votes. A live poll past this time is closed automatically when someone opens the voting page.',
        'manage_poll' => 'Edits the poll title, description, end time, state and options. Saving replaces all options, which also removes the votes on them. Polls are tournament-wide, so this needs the manage-polls permission on every delegation (a global grant).',
        'delete_poll' => 'Deletes the poll and its options. Needs the manage-polls permission on every delegation (a global grant).',
        'view_poll' => 'Opens the poll to read it and, if the poll is live, to vote. Voting needs the vote permission.',
        'create_poll' => 'Opens the form to create a poll. Polls are tournament-wide, so this needs the manage-polls permission on every delegation (a global grant).',
        'end_time' => 'How many minutes from now the poll closes. It is counted from the moment you save, not from an earlier value.',
        'state' => 'Live polls accept votes until the end time, draft polls are listed but cannot be voted on, closed polls show results only.',
        'options' => 'The choices people can vote for. Each delegation votes for one option per poll. Add or delete rows to change them.',
        'votes' => 'How many delegations have voted for this option. Each delegation has one vote per poll. The numbers update by themselves when live updates are on, otherwise the page refreshes every few seconds.',
        'vote' => 'Casts or changes your delegation\'s single vote in this poll. Needs the vote permission on your delegation and a live poll that has not passed its end time.',
        'unvote' => 'Withdraws your delegation\'s vote. Any member of the delegation can do it while the poll is open.',
        'leader_only' => 'Each delegation has one vote, cast by its leader. Your account is not a delegation leader, so you can follow the poll but not vote.',
        'no_delegation' => 'Votes belong to delegations. Your account is not a member of one (the host, for example), so it has no vote.',
        'delegation_vote' => 'Your delegation has one vote per poll. Any member with the vote permission can cast it or change it until the poll closes; a second member does not add a second vote.',
    ],

    'comments' => [
        'view_questions' => 'Lists the questions of this section so you can read and add comments on each.',
        'view_comments' => 'Opens the question text next to all comments on it, newest first.',
        'add_comment' => 'Opens the form to write a comment on this question. Everyone who can open the comments page sees it. Needs the comment permission.',
        'comment_text' => 'Your comment or question about this question text. It is saved with your name and shown to everyone who can read comments.',
        'categorize' => 'Asks the AI to group all comments on this question into categories with a short summary. Only shown when the comment grouping AI feature is on; needs the manage-polls permission.',
    ],

    'moderation' => [
        'state' => 'Marks of a delegation in one section are open (examiners edit), submitted (waiting for the reviewer and then the host, examiners locked out) or moderated (final, locked for everyone).',
        'submit' => 'Hands the marks of this delegation and section to the host for moderation. After this the examiners cannot change them. Needs the grade permission on the delegation.',
        'finalise' => 'Finalises the submitted marks, once a reviewer has approved them, and locks them for everyone until the host unlocks them. Needs the manage-exam permission.',
        'unlock' => 'Reopens submitted or moderated marks for the examiners. A reason is required and is kept in the history. Needs the manage-exam permission.',
        'history' => 'Who submitted, finalised or unlocked these marks and when, with the reason given for an unlock.',
        'delegation_list' => 'Only delegations you can view are listed. Pick one to see its sections and enter marks.',
        'sections' => 'Opens the marking table of this delegation for this section.',
        'serial' => 'The serial number of the student, made of the delegation tag and a running number.',
        'question_marks' => 'Points for this student on this question. Half points are allowed (step 0.5); an empty box leaves the stored mark unchanged.',
        'total' => 'The sum of the marks shown for this student in this section, calculated from the stored values.',
        'select' => 'Only ticked students are saved. It ticks itself when you change one of their marks, so untick it to skip a row.',
        'save_marks' => 'Saves the marks of every ticked student. Needs the grade permission on this delegation; without it the button is hidden.',
        'read_sheet_intro' => 'Reading uses the approved AI model picked here. The sheet is sent to that provider; PDF, JPG and PNG only, with limits on size, pages and readings per day.',
        'read_sheet' => 'Sends this student\'s uploaded sheet for this section to the AI, which transcribes each answer and suggests a mark. You review the suggestions before anything is saved. Needs the grade permission.',
        'reading_review' => 'The AI\'s reading of one answer sheet. Every value is a suggestion; check it against the sheet and correct it before saving. Each reading is kept for audit.',
        'reading_transcription' => 'What the AI read on the sheet, with formulas written as LaTeX text. It can misread handwriting, so compare it with the sheet.',
        'reading_confidence' => 'How sure the AI says it is about its reading and mark, from 0 to 100%. A low value means check this answer closely.',
        'reading_mark' => 'Prefilled with the AI\'s suggestion, never above the question\'s maximum. Change it as needed; an empty box leaves the stored mark unchanged.',
        'reading_save' => 'Saves these marks for this student exactly as the Save Marks button on the marking table does, with the same checks.',
    ],

    'results' => [
        'visibility' => 'The host sees every mark at any time. Before the results are published a delegation sees only its own students and only the sections already moderated, ranked among themselves; after publishing everyone with the view permission sees the full ranking.',
        'rank' => 'Students with the same total share a rank and the next rank is skipped (1, 2, 2, 4). Students without any mark in what is shown are listed without a rank.',
        'percent' => 'Marks on questions with a known maximum divided by the sum of those maximums. Questions without a maximum count in the total but not in the percentage.',
        'provisional' => 'Provisional means the results are not published or a section of this delegation is not moderated yet, so a mark may still change.',
        'filter' => 'Narrow the table to one delegation, or score by a single section. You can only choose delegations you are allowed to see.',
        'summary' => 'Per delegation: students listed, how many have marks, the average total of those and the best total.',
        'medals' => 'Optional cut-offs: each share is a part of the ranked students (default gold 8%, silver 17%, bronze 25%), counted cumulatively from the top. A tie on a boundary gets the better medal; an honourable mention is full marks on a question with a known maximum. Needs the manage-exam permission on every delegation.',
        'medal_column' => 'Medal worked out from the rank and the cut-offs below. Shown only to the host or after publishing.',
        'publish' => 'Makes the full ranking visible to everyone with the view permission. Every delegation and section must be moderated, or you confirm an override with a reason; the action is recorded. Needs the manage-exam permission on every delegation.',
        'unpublish' => 'Hides the full ranking again so delegations see only their own moderated sections. A reason is required and recorded. Needs the manage-exam permission on every delegation.',
        'export_csv' => 'Downloads the table as it is shown to you, with the same visibility and filters. Text cells that could run as a spreadsheet formula get a leading apostrophe.',
        'export_xlsx' => 'Downloads the same table as an XLSX workbook, with the same visibility and filters. Text is stored as text cells, never as formulas; marks are numbers.',
        'export_pdf' => 'Downloads a printable results sheet with the same visibility and filters as the table.',
        'history' => 'Who published or hid the results and when, with the reason given.',
    ],

    'audit' => [
        'index' => 'Every recorded change: grants, users, marks, moderation, translations, results and AI settings, newest first. Events cannot be edited or deleted. Needs the manage-users permission on every delegation.',
        'mine' => 'The changes recorded for your delegation: marks, moderation, translations and grants. Shown to the leader of a delegation; you never see another delegation\'s events.',
        'filter_actor' => 'The numeric id of the user who made the change.',
        'filter_action' => 'The start of an action name, for example marks, moderation, grant or results.publish.',
    ],

    'downloads' => [
        'select_language' => 'Pick the original paper or a translation. You only see translations of delegations you belong to, unless you have a global translate grant.',
        'untranslated' => 'Opens the original, untranslated exam sections for download.',
        'translated' => 'Opens the sections of this delegation and language for download.',
        'download_pdf' => 'Builds one PDF of the whole section, with the saved header and footer, and downloads it. Questions are split over pages by length.',
    ],

    'users' => [
        'team' => 'The delegation code written on the account, such as USA. The permissions that really apply come from the grants, not from this field alone.',
        'recovery_email' => 'Where password reset links for a generated team account go, shown masked. Only the guest who generated the team sets it; a dash means none, so a lost password must be reset by you.',
        'role' => 'The legacy role of the account (Admin, Leader or Examiner). It creates matching grants automatically; extra access is given on the Grants page.',
        'grants' => 'Opens the page where you give or remove permission bundles for this user, per delegation or for all. Needs the manage-users permission.',
        'delete_user' => 'Deletes the user account after a confirmation. Needs the manage-users permission.',
        'create_user' => 'Opens the form to create a new user account. Needs the manage-users permission.',
        'password' => 'At least 8 characters.',
        'delegation_field' => 'The delegation code for this user, such as USA. It is saved in upper case and is required whenever you choose a role.',
        'role_field' => 'Admin, Leader or Examiner create their usual grants automatically. Choose None to start with no access and add grants afterwards.',
        'grants_role' => 'A bundle of permissions: read-only (view), translator, grader, voter, participant, examiner, leader, delegation-full, admin or host. The brackets list the permissions it contains. manage-polls only works when granted on every delegation, because polls belong to the whole tournament; delegation-full on a single delegation does not let you manage polls.',
        'grants_delegation' => 'The delegation the bundle applies to. All delegations makes it a global grant that covers every delegation, including future ones.',
        'add_grant' => 'Gives the user this bundle on this delegation.',
        'remove_grant' => 'Removes this bundle from the user on that delegation. Other grants stay. A user with no grants can sign in but cannot do anything.',
        'permission_grant' => 'A single permission given directly rather than through a bundle; it cannot be removed here.',
    ],

    'delegations' => [
        'code' => 'The unique code, the tag in capitals plus an optional number, for example USA or USA-10. Users and students link to it.',
        'delete' => 'Deletes the delegation after a confirmation, together with its students and their data. Needs the manage-exam permission.',
        'create' => 'Opens the form to add a delegation. Needs the manage-exam permission.',
        'tag' => 'Up to three letters, usually the country code. The code shows it in capitals, and it prefixes the student serial numbers.',
        'number' => 'Optional. Adds a number to the code (USA-10) so one country can have several delegations.',
    ],

    'students' => [
        'serial' => 'Generated automatically from the delegation tag and the next free number, for example USA003.',
        'add_student' => 'Opens the form to add a student to a delegation. Needs the manage-exam permission.',
        'delete_student' => 'Deletes the student after a confirmation. Needs the manage-exam permission.',
    ],

    'submissions' => [
        'upload' => 'Opens the form to upload a student answer sheet as a PDF or as photos. Needs the grade permission on the student\'s delegation, or manage-exam.',
        'pdf_file' => 'One PDF, or photos (JPG or PNG) of the pages in order; select them all at once. Photos are combined into one PDF and their location and camera data is removed. A new upload replaces the sheet but the earlier version is kept. Not possible once the marks are moderated.',
        'download' => 'Downloads the answer sheet as a PDF named after the student serial number and the section.',
        'delete' => 'Deletes the uploaded answer sheet. Needs the manage-exam permission.',
    ],

    'ai' => [
        'providers' => 'Whether the server has an API key for each provider. Keys are only set in the server .env file, never on this page.',
        'usage_link' => 'Shows the number of AI calls, failures, tokens and estimated cost per feature, and the most recent calls.',
        'overridden' => 'Saved override means the values here replace the defaults from the server configuration. Defaults from config means nothing was saved yet.',
        'provider' => 'Which company answers for this feature. None disables the feature, and its buttons disappear for users.',
        'model' => 'The model name at that provider, for example gpt-4o-mini. A wrong name makes calls fail.',
        'temperature' => 'From 0 to 2. Low values give steadier, more literal output; high values give more varied output.',
        'max_tokens' => 'The longest answer the AI may produce, from 1 to 32000 tokens. Longer questions need a higher value or the answer is cut off.',
        'fallback_provider' => 'A second provider that is tried when the first one fails. None means no second try.',
        'fallback_model' => 'The model name used at the fallback provider.',
        'save' => 'Saves these values as an override for this feature only. Needs the manage-users permission.',
        'reset' => 'Deletes the saved override so the feature goes back to the defaults from the server configuration.',
        'usage_failed' => 'Calls that returned an error or timed out.',
        'usage_tokens' => 'Tokens sent to the model (input) and received from it (output); providers bill by these.',
        'usage_cost' => 'An estimate in US dollars from the price table in the configuration. Models missing there count as zero, so check your provider invoice.',
        'usage_ms' => 'How long the call took, in milliseconds.',
        'adapters' => 'Each AI provider the server knows and the models it offers. Key set means the server .env has its API key, so its models can be used.',
        'add_model' => 'Adds a model id the list does not have yet, for example a newer model of that provider. Needs the manage-users permission.',
        'model_vision' => 'Tick if this model accepts images. Only such models can be approved for answer sheet reading; ticking it for a text-only model makes those readings fail.',
        'model_price' => 'Price in US dollars per million input and output tokens, used for the cost estimate on the usage page. Leave empty if unknown; such calls count as zero cost.',
        'model_output_price' => 'Price in US dollars per million output tokens (the text the model writes back). Used with the input price for the cost estimate; leave empty if unknown.',
        'remove_model' => 'Removes a model the host added. It also disappears from every feature it was approved for.',
        'allowed_models' => 'Users may pick only the ticked models for this feature. With none ticked, the feature uses its provider and model from the AI settings page.',
        'default_model' => 'The global default, preselected for anyone who has not chosen their own. Without one, the first ticked model is preselected.',
        'save_allowlist' => 'Saves the approved models and the default for this feature only.',
        'models_catalog' => 'Every AI model the server offers, its price and which features may use it. Default marks the model preselected for that feature.',
        'model_picker' => 'Choose which approved AI model answers this request. The host sets the global default. Set as my default saves your own, and it is used when you do not pick a model.',
    ],

    'showcase' => [
        'page' => 'Each card is one feature of the site. Try it opens a live example; a greyed card names the permission it needs, which the host can grant. The examples are set up by php artisan olym:demo.',
        'voting' => 'Opens an example poll that never closes. Voting needs the vote permission on a delegation; one vote counts per delegation.',
        'translation' => 'Opens the showcase question\'s draft translation for your delegation (the host gets the first delegation). Needs the translate permission.',
        'ai_translation' => 'Opens the same draft at the AI controls: generate a translation and a critique. Needs translate, AI enabled for your account and an AI provider set up by the host.',
        'model_compare' => 'Opens the same draft at the model compare panel, which runs two approved AI models side by side. Needs translate and AI enabled.',
        'help_chat' => 'Opens the help chat panel. It is shown when an AI provider is set up for the help chat and AI is enabled for your account.',
        'tour' => 'Restarts the first-login tour from its first step. It shows only the pages your grants open.',
        'leader_authoring' => 'Opens the new-section form. A leader\'s sections and questions are seen only by their delegation and the host, and never count in results. Needs the host to turn leader authoring on and the author permission (in the leader bundle).',
        'comments' => 'Opens a question with example comments. Commenting needs the comment permission; grouping the comments with AI needs manage-polls.',
        'answer_reading' => 'Opens the marks page of a section whose answer sheet waits to be read by AI. Needs the grade permission on that delegation.',
        'moderation' => 'Opens marks that a delegation has submitted and that wait for the host to moderate. Needs grade on that delegation, or manage-exam.',
        'review' => 'Opens marks that a delegation has submitted and that wait for the reviewer (organising team, not part of the delegation) to approve them or send them back with a reason. Needs the review permission.',
        'results' => 'Opens the results board; CSV export downloads the same table. Unpublished results are visible to the host only.',
        'ai_admin' => 'Opens the AI adapter settings (providers and models per feature) and the usage and cost log. Needs manage-users.',
        'language' => 'Pick the interface language in the menu or on the login page; the host can edit any text under Language texts (manage-users).',
        'audit' => 'Opens the audit log of every change (manage-users), or for a delegation leader the changes to their own delegation.',
        'users' => 'Opens the user list, where accounts are created and given grants per delegation. Needs manage-users.',
        'team_generator' => 'The login page can generate a test delegation with four accounts for a guest, deleted after 14 days; the host switches it on.',
        'simulation' => 'Copy this command and run it on the server to play a whole tournament through the real routes. It wipes the database.',
    ],

    'help_chat' => [
        'panel' => 'Ask in your own words how to do something on this site. It answers from the site help texts and your own permissions, and it cannot change anything for you.',
        'model' => 'Which approved AI model answers your questions. The host chooses which models are offered.',
        'clear' => 'Forgets this conversation. It is kept only for your current sign-in, never saved in the database.',
    ],

    'login' => [
        'request_test_account' => 'To get a temporary test account, email the address shown with your country code and the bundles or permissions you want from the lists. The account belongs to a new test delegation and expires after the number of days stated. Bundles and permissions that include set-questions, manage-exam or manage-users are not offered by default.',
        'team_generator' => 'Creates a new test delegation for the country you choose, with four accounts: a leader, a grader, a translator and a reviewer (organising team, not part of the delegation). The emails and passwords are shown once, right after you generate them, so copy them before leaving the page. The accounts can use the AI features within a small daily limit, one team can be generated per network per day, and the accounts are deleted after 14 days.',
        'team_country' => 'The list shows Country (Language). It includes only countries whose main language can be translated and printed. A country whose language is the source language is left out, because that team would have nothing to translate. The delegation gets the next free number for that country, for example FRA-12.',
        'team_recovery_email' => 'Optional. Password reset links for these accounts go to this address, because their own addresses are not real mailboxes. Leave it empty and a lost password can only be reset by the host.',
    ],

    /*
     * First-login tour steps (App\Support\Tour\TourSteps). Not shown by <x-help>; the
     * tour shows only the steps the user's grants allow.
     */
    'tour' => [
        'welcome' => [
            'title' => 'Welcome',
            'body' => 'This short tour shows the few things your account can do here. You can skip it at any time and restart it from your name menu.',
        ],
        'content' => [
            'title' => 'Sections and questions',
            'body' => 'The dashboard lists the exam sections. Create sections and questions there, edit their text and see each question\'s history.',
        ],
        'delegations' => [
            'title' => 'Delegations',
            'body' => 'On the dashboard, open All delegations to add or remove the countries and teams that take part.',
        ],
        'users' => [
            'title' => 'Users and grants',
            'body' => 'On the dashboard, Manage Users creates accounts and gives each person grants, such as translator or leader, on one delegation or on all of them.',
        ],
        'results_publish' => [
            'title' => 'Results',
            'body' => 'Results shows the ranking. As host you decide when to publish it to everyone and when to award the medals.',
        ],
        'ai' => [
            'title' => 'AI settings',
            'body' => 'On the dashboard, AI Settings controls which AI providers and models are on and shows what the AI features cost.',
        ],
        'translate' => [
            'title' => 'Translations',
            'body' => 'Translate the questions into your delegation\'s language, save drafts, compare AI suggestions and mark a section final when it is done.',
        ],
        'vote' => [
            'title' => 'Voting',
            'body' => 'Open polls appear here. Cast your delegation\'s vote and watch the live tally.',
        ],
        'polls' => [
            'title' => 'Polls',
            'body' => 'Create polls here, open and close them, and watch the live tally while delegations vote.',
        ],
        'moderation' => [
            'title' => 'Marking',
            'body' => 'Enter and submit your delegation\'s marks, and review the coordinators\' moderation of them.',
        ],
        'results' => [
            'title' => 'Results',
            'body' => 'Published results appear here as soon as the host releases them.',
        ],
        'browse' => [
            'title' => 'Browsing the exam',
            'body' => 'Open the dashboard to read the exam sections and their questions. Your account can look but not change anything.',
        ],
        'comment' => [
            'title' => 'Comments',
            'body' => 'Send comments on the questions here, so the exam team can improve the wording.',
        ],
        'help' => [
            'title' => 'Help chat',
            'body' => 'Ask the help assistant how to do something on this site. It only explains and never changes anything.',
        ],
        'profile' => [
            'title' => 'Your menu',
            'body' => 'Your name menu holds your profile and the Restart tour button, in case you want to see this again.',
        ],
    ],
];
