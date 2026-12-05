/**
 * Businora - AI Post Image Generator — Dashboard Generator JavaScript
 *
 * Implements the step-by-step modal uploader/parser generator, slider previews,
 * custom manual prompt regenerations, slide deletions, and final gallery commits.
 */

( function () {
	'use strict';

	/**
	 * Single show/hide mechanism shared by markup, PHP and JS (defined in businora-admin.css).
	 * Never toggle element.style.display; each component's visible display mode lives in CSS.
	 */
	const HIDDEN_CLASS = 'businora-is-hidden';

	function escapeHtml( value ) {
		return String( value ?? '' ).replace( /[&<>"']/g, ( character ) => ( {
			'&': '&amp;',
			'<': '&lt;',
			'>': '&gt;',
			'"': '&quot;',
			"'": '&#039;'
		} )[ character ] );
	}

	function safeImageUrl( value ) {
		try {
			const url = new URL( String( value || '' ), window.location.origin );
			return ( 'http:' === url.protocol || 'https:' === url.protocol ) ? url.href : '';
		} catch ( error ) {
			return '';
		}
	}

	// Generator State Management.
	const state = {
		step: 1,
		title: '',
		content: '',
		postId: 0,
		concepts: { featured: '', inline: [] },
		images: [], // List of { type: 'featured'|'inline', concept: '...', url: '...', heading_index: 0 }
		activeSlide: 0
	};

	// ── Loading Overlay Controls ─────────────────────────────────────────────

	function showLoader( text ) {
		const loader = document.getElementById( 'businora-premium-loader' );
		const loaderText = document.getElementById( 'businora-loader-text' );
		if ( ! loader ) {
			return;
		}
		if ( loaderText && text ) {
			loaderText.textContent = text;
		}
		loader.classList.remove( HIDDEN_CLASS );
		// Force reflow so the opacity transition runs.
		loader.offsetHeight;
		loader.classList.add( 'businora-is-active' );
	}

	function hideLoader() {
		const loader = document.getElementById( 'businora-premium-loader' );
		if ( ! loader ) {
			return;
		}
		loader.classList.remove( 'businora-is-active' );
		setTimeout( () => {
			if ( ! loader.classList.contains( 'businora-is-active' ) ) {
				loader.classList.add( HIDDEN_CLASS );
			}
		}, 250 );
	}

	// ── Modal Elements & Listeners ──────────────────────────────────────────

	function initGenerator() {
		const launchBtn  = document.getElementById( 'businora-launch-generator-btn' );
		const modal      = document.getElementById( 'businora-generator-modal' );
		const closeBtn   = modal?.querySelector( '.businora-modal-close' );

		if ( ! launchBtn || ! modal ) {
			return;
		}

		launchBtn.addEventListener( 'click', () => {
			openModal();
		} );

		closeBtn.addEventListener( 'click', () => {
			closeModal();
		} );

		// Close modal on overlay click.
		modal.addEventListener( 'click', ( e ) => {
			if ( e.target === modal ) {
				closeModal();
			}
		} );

		// Search Input Auto-complete event listeners
		const searchInput = document.getElementById( 'businora-generator-post-search' );
		const resultsDiv = document.getElementById( 'businora-post-search-results' );

		if ( searchInput && resultsDiv ) {
			let searchTimeout = null;

			searchInput.addEventListener( 'input', () => {
				clearTimeout( searchTimeout );
				const val = searchInput.value.trim();
				if ( val.length < 2 ) {
					loadPostsList( '' );
					return;
				}
				searchTimeout = setTimeout( () => {
					loadPostsList( val );
				}, 300 );
			} );

			searchInput.addEventListener( 'focus', () => {
				if ( resultsDiv.innerHTML === '' ) {
					loadPostsList( searchInput.value.trim() );
				} else {
					resultsDiv.classList.remove( HIDDEN_CLASS );
				}
			} );

			// Timeout allows the click event on a result item to fire before the box is hidden.
			searchInput.addEventListener( 'blur', () => {
				setTimeout( () => {
					resultsDiv.classList.add( HIDDEN_CLASS );
				}, 200 );
			} );

			document.addEventListener( 'click', ( e ) => {
				if ( ! searchInput.contains( e.target ) && ! resultsDiv.contains( e.target ) ) {
					resultsDiv.classList.add( HIDDEN_CLASS );
				}
			} );
		}

		initStepButtons();
	}

	function openModal() {
		const modal = document.getElementById( 'businora-generator-modal' );
		const searchInput = document.getElementById( 'businora-generator-post-search' );
		const selectHidden = document.getElementById( 'businora-generator-post-select' );
		const resultsDiv = document.getElementById( 'businora-post-search-results' );

		if ( searchInput ) {
			searchInput.value = '';
		}
		if ( selectHidden ) {
			selectHidden.value = '';
		}
		if ( resultsDiv ) {
			resultsDiv.innerHTML = '';
			resultsDiv.classList.add( HIDDEN_CLASS );
		}

		modal.classList.remove( HIDDEN_CLASS );
		state.step = 1;
		showStep( 1 );
		loadPostsList( '' );
	}

	function closeModal() {
		const modal = document.getElementById( 'businora-generator-modal' );
		modal.classList.add( HIDDEN_CLASS );
	}

	function showStep( stepNum ) {
		state.step = stepNum;
		document.querySelectorAll( '.businora-generator-step' ).forEach( ( step ) => {
			step.classList.add( HIDDEN_CLASS );
		} );
		const currentStepEl = document.getElementById( `businora-generator-step-${ stepNum }` );
		if ( currentStepEl ) {
			currentStepEl.classList.remove( HIDDEN_CLASS );
		}

		const modal = document.getElementById( 'businora-generator-modal' );
		if ( modal ) {
			if ( stepNum === 1 ) {
				modal.classList.add( 'businora-modal-overflow-visible' );
			} else {
				modal.classList.remove( 'businora-modal-overflow-visible' );
			}
		}
	}

	// ── Step 1: Tabs & Dropdowns ─────────────────────────────────────────────



	async function loadPostsList( searchQuery = '' ) {
		const resultsDiv = document.getElementById( 'businora-post-search-results' );
		const selectHidden = document.getElementById( 'businora-generator-post-select' );
		const searchInput = document.getElementById( 'businora-generator-post-search' );
		if ( ! resultsDiv ) {
			return;
		}

		try {
			resultsDiv.innerHTML = '<div class="businora-search-result-item--empty">Searching posts...</div>';
			resultsDiv.classList.remove( HIDDEN_CLASS );

			const params = {
				action: 'businora_generator_get_posts',
				nonce: businoraData.nonces.dashboard_generator
			};
			if ( searchQuery ) {
				params.search = searchQuery;
			}

			const response = await fetch( businoraData.ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: new URLSearchParams( params )
			} );
			const result = await response.json();

			if ( result.success ) {
				resultsDiv.innerHTML = '';
				if ( result.data.length === 0 ) {
					resultsDiv.innerHTML = '<div class="businora-search-result-item--empty">No matching posts found.</div>';
				} else {
					result.data.forEach( ( p ) => {
						const item = document.createElement( 'div' );
						item.className = 'businora-search-result-item';
						item.textContent = p.title;
						item.dataset.id = p.id;
						
						item.addEventListener( 'mousedown', ( e ) => {
							e.preventDefault();
							searchInput.value = p.title;
							selectHidden.value = p.id;
							resultsDiv.classList.add( HIDDEN_CLASS );
						} );
						
						resultsDiv.appendChild( item );
					} );
				}
			} else {
				resultsDiv.innerHTML = '<div class="businora-search-result-item--empty">Failed to load posts</div>';
			}
		} catch ( e ) {
			resultsDiv.innerHTML = '<div class="businora-search-result-item--empty">Failed to load posts</div>';
		}
	}

	// ── Step Transitions ─────────────────────────────────────────────────────

	function initStepButtons() {
		// Analyze content.
		document.getElementById( 'businora-generator-analyze-btn' )?.addEventListener( 'click', handleAnalyzeContent );

		// Step 2 buttons.
		document.getElementById( 'businora-generator-back-to-1' )?.addEventListener( 'click', () => showStep( 1 ) );
		document.getElementById( 'businora-generator-generate-btn' )?.addEventListener( 'click', handleGeneratePreviews );

		// Step 3 buttons.
		document.getElementById( 'businora-generator-back-to-2' )?.addEventListener( 'click', () => showStep( 2 ) );
		document.getElementById( 'businora-generator-complete-btn' )?.addEventListener( 'click', handleCompleteGenerator );

		// Slider Navigation.
		document.getElementById( 'businora-generator-prev-slide' )?.addEventListener( 'click', () => navigateSlider( -1 ) );
		document.getElementById( 'businora-generator-next-slide' )?.addEventListener( 'click', () => navigateSlider( 1 ) );
	}

	async function handleAnalyzeContent( e ) {
		const btn = e.target;
		btn.disabled = true;
		const originalText = btn.textContent;
		btn.textContent = 'Analyzing Content...';

		const formData = new FormData();
		formData.append( 'action', 'businora_generator_analyze' );
		formData.append( 'nonce', businoraData.nonces.dashboard_generator );

		const postSelect = document.getElementById( 'businora-generator-post-select' );
		const postId = postSelect?.value ?? '';
		if ( ! postId ) {
			window.businoraToast( 'Please choose a post to analyze.', 'error' );
			btn.disabled = false;
			btn.textContent = originalText;
			return;
		}
		formData.append( 'post_id', postId );

		showLoader( 'Analyzing content structure and recommending visual concepts...' );

		try {
			const response = await fetch( businoraData.ajaxUrl, {
				method: 'POST',
				body: formData
			} );
			const result = await response.json();

			if ( result.success ) {
				state.title = result.data.title;
				state.content = result.data.content;
				state.postId = parseInt( result.data.post_id || '0', 10 );
				state.concepts = result.data.concepts;

				populateStep2Concepts();
				showStep( 2 );
			} else {
				window.businoraToast( result.data?.message || 'Content analysis failed.', 'error' );
			}
		} catch ( error ) {
			window.businoraToast( 'Failed to communicate with analysis server.', 'error' );
		} finally {
			btn.disabled = false;
			btn.textContent = originalText;
			hideLoader();
		}
	}

	function populateStep2Concepts() {
		const container = document.getElementById( 'businora-concepts-form' );
		if ( ! container ) {
			return;
		}

		const featuredText = state.concepts?.featured?.original_title || state.title || '';
		let html = `
			<div class="businora-field-group">
				<label class="businora-field-label">Featured Image Subject/Concept Title</label>
			<textarea id="businora-concept-featured" class="businora-input businora-textarea-full" rows="2">${ escapeHtml( featuredText ) }</textarea>
			</div>
		`;

		const inlineItems = state.concepts?.inline || [];
		inlineItems.forEach( ( item, idx ) => {
			html += `
				<div class="businora-field-group businora-inline-field-group businora-mt-md" data-index="${ escapeHtml( item.index ) }">
					<div class="businora-inline-field-header">
						<label class="businora-field-label businora-inline-field-label businora-mb-0">Inline Image ${ idx + 1 } Concept Title</label>
						<button type="button" class="businora-btn-delete-inline-concept" data-index="${ escapeHtml( item.index ) }" title="Delete this inline image concept">
							<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
							Delete
						</button>
					</div>
					<textarea class="businora-input businora-concept-inline businora-textarea-full" rows="2" data-index="${ escapeHtml( item.index ) }">${ escapeHtml( item.original_heading || '' ) }</textarea>
					<p class="businora-field-hint businora-field-hint--tip">Tip: You can edit or rewrite this title to guide the inline image concept.</p>
				</div>
			`;
		} );

		container.innerHTML = html;

		// Bind delete handlers for inline concept fields.
		container.querySelectorAll( '.businora-btn-delete-inline-concept' ).forEach( ( btn ) => {
			btn.addEventListener( 'click', ( e ) => {
				const groupEl = e.currentTarget.closest( '.businora-inline-field-group' );
				if ( groupEl ) {
					const idxToRemove = parseInt( e.currentTarget.dataset.index || '0', 10 );
					groupEl.remove();

					// Remove item from state.concepts.inline array.
					if ( Array.isArray( state.concepts?.inline ) ) {
						state.concepts.inline = state.concepts.inline.filter( ( item ) => parseInt( item.index, 10 ) !== idxToRemove );
					}

					// Re-label remaining inline image fields sequentially.
					const remainingGroups = container.querySelectorAll( '.businora-inline-field-group' );
					remainingGroups.forEach( ( grp, newIdx ) => {
						const labelEl = grp.querySelector( '.businora-inline-field-label' );
						if ( labelEl ) {
							labelEl.textContent = `Inline Image ${ newIdx + 1 } Concept Title`;
						}
					} );
				}
			} );
		} );
	}



	// ── Dynamic Slider Generation ────────────────────────────────────────────

	async function handleGeneratePreviews( e ) {
		const btn = e.target;
		btn.disabled = true;
		const originalText = btn.textContent;
		btn.textContent = 'Generating Previews...';

		// Retrieve final edited titles.
		const featuredVal = document.getElementById( 'businora-concept-featured' )?.value ?? '';
		const inlineElements = document.querySelectorAll( '.businora-concept-inline' );
		const stylePrompt = ( document.getElementById( 'businora-style-prompt' )?.value ?? '' ).trim();

		const queue = [];
		
		// Featured image customization check (skip if empty)
		if ( featuredVal.trim() !== '' ) {
			const originalFeaturedTitle = state.concepts?.featured?.original_title || state.title || '';
			let featuredConceptToSend = state.concepts?.featured?.concept || featuredVal;
			if ( featuredVal.trim() !== originalFeaturedTitle.trim() ) {
				featuredConceptToSend = featuredVal;
			}

			queue.push( {
				type: 'featured',
				concept: featuredConceptToSend,
				display_title: featuredVal,
				heading_index: 0
			} );
		}

		// Inline images customization check (skip if empty)
		inlineElements.forEach( ( input ) => {
			if ( input.value.trim() === '' ) {
				return;
			}
			const idx = parseInt( input.dataset.index || '0', 10 );
			
			// Find matching concept by index
			const match = state.concepts?.inline?.find( item => parseInt( item.index, 10 ) === idx );
			
			let inlineConceptToSend = input.value;
			if ( match ) {
				const originalHeading = match.original_heading || '';
				if ( input.value.trim() === originalHeading.trim() ) {
					inlineConceptToSend = match.concept;
				}
			}

			queue.push( {
				type: 'inline',
				concept: inlineConceptToSend,
				display_title: input.value,
				heading_index: idx
			} );
		} );

		if ( queue.length === 0 ) {
			window.businoraToast( 'Please fill in at least one image title before generating.', 'error' );
			btn.disabled = false;
			btn.textContent = originalText;
			return;
		}

		state.images = [];
		showStep( 3 );

		// Set up mock slides with loading skeleton displays first.
		const container = document.getElementById( 'businora-slides-container' );
		container.innerHTML = '';
		queue.forEach( ( item, idx ) => {
			state.images[ idx ] = {
				type: item.type,
				concept: item.display_title,
				url: '',
				meta: null
			};

			const slide = document.createElement( 'div' );
			slide.className = 'businora-generator-slide businora-skeleton';
			slide.id = `businora-generator-slide-${ idx }`;
			slide.classList.toggle( HIDDEN_CLASS, idx !== 0 );
			slide.innerHTML = `
				<div class="businora-generator-slide__preview">
					<div class="businora-slide-loading-overlay">
						<span class="businora-slide-loading-text">Generating visual preview for: "${ escapeHtml( item.display_title ) }"...</span>
					</div>
				</div>
			`;
			container.appendChild( slide );
		} );

		state.activeSlide = 0;
		updateSliderCounter( queue.length );

		showLoader( 'Generating high-quality featured and inline image previews using AI...' );

		// Helper function for async job queue concept generation.
		async function generateDirectConcept( item, idx ) {
			try {
				// 1. Start Job (< 1s execution, impossible to hit 504 timeout)
				const startResponse = await fetch( businoraData.ajaxUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: new URLSearchParams( {
						action: 'businora_generator_start_job',
						nonce: businoraData.nonces.dashboard_generator,
						image_type: item.type,
						concept_title: item.concept, // AI concept is sent for prompt composition
						post_title: state.title,
						content: state.content,
						style_prompt: stylePrompt
					} )
				} );

				let startResult;
				try {
					startResult = await startResponse.json();
				} catch ( parseErr ) {
					renderSlideError( idx, item.display_title, `Server Response Error (${ startResponse.status }: ${ startResponse.statusText || 'Timeout' })` );
					return;
				}

				if ( ! startResult.success ) {
					const errMsg = startResult.data?.message || startResult.message || 'Generation queueing failed.';
					renderSlideError( idx, item.display_title, errMsg );
					return;
				}

				// Direct url return fallback (if cached or pre-rendered)
				if ( startResult.data?.image_url ) {
					const imgData = {
						type: item.type,
						concept: item.display_title,
						ai_concept: item.concept,
						url: startResult.data.image_url,
						heading_index: item.heading_index,
						meta: startResult.data
					};
					state.images[ idx ] = imgData;
					renderSlide( idx, imgData );
					return;
				}

				const jobId = startResult.data?.job_id;
				if ( ! jobId ) {
					renderSlideError( idx, item.display_title, 'No job ID received from server.' );
					return;
				}

				// 2. Poll job status until completed or failed (short-polling every 2.5s)
				const maxAttempts = 48; // 48 * 2.5s = 120s max
				let attempts = 0;

				while ( attempts < maxAttempts ) {
					await new Promise( resolve => setTimeout( resolve, 2500 ) );
					attempts++;

					const pollResponse = await fetch( businoraData.ajaxUrl, {
						method: 'POST',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: new URLSearchParams( {
							action: 'businora_generator_check_job',
							nonce: businoraData.nonces.dashboard_generator,
							job_id: jobId
						} )
					} );

					let pollResult;
					try {
						pollResult = await pollResponse.json();
					} catch ( pollErr ) {
						continue; // Retry on transient network blip
					}

					if ( ! pollResult.success ) {
						renderSlideError( idx, item.display_title, pollResult.data?.message || 'Job status check failed.' );
						return;
					}

					const jobData = pollResult.data || {};
					if ( jobData.status === 'completed' && jobData.image_url ) {
						const imgData = {
							type: item.type,
							concept: item.display_title,
							ai_concept: item.concept,
							url: jobData.image_url,
							heading_index: item.heading_index,
							meta: jobData
						};
						state.images[ idx ] = imgData;
						renderSlide( idx, imgData );
						return;
					} else if ( jobData.status === 'failed' ) {
						renderSlideError( idx, item.display_title, jobData.error_message || 'Image generation failed.' );
						return;
					}
				}

				renderSlideError( idx, item.display_title, 'Generation timed out after 2 minutes.' );
			} catch ( error ) {
				renderSlideError( idx, item.display_title, error.message || 'Communication failure during generation.' );
			}
		}

		try {
			// Execute concept generation requests sequentially to prevent web server gateway timeouts.
			for ( let i = 0; i < queue.length; i++ ) {
				await generateDirectConcept( queue[ i ], i );
			}
		} finally {
			btn.disabled = false;
			btn.textContent = originalText;
			hideLoader();
		}
	}

	function renderSlide( idx, data ) {
		const slide = document.getElementById( `businora-generator-slide-${ idx }` );
		if ( ! slide ) {
			return;
		}

		slide.classList.remove( 'businora-skeleton' );
		const imageUrl = safeImageUrl( data.url );
		slide.innerHTML = `
			<div class="businora-generator-slide__image-wrap">
				<img src="${ escapeHtml( imageUrl ) }" alt="${ escapeHtml( data.concept ) }" class="businora-generator-slide__img" />
			</div>
			<div class="businora-generator-slide__caption">
				<h4>${ data.type === 'featured' ? 'Featured Image Title:' : 'Inline Image Title:' }</h4>
				<p><em>"${ escapeHtml( data.concept ) }"</em></p>
			</div>
			<div class="businora-generator-slide__controls">
				<button type="button" class="businora-btn businora-btn--secondary businora-btn-regen-trigger" data-index="${ idx }">Regenerate with prompt</button>
				<button type="button" class="businora-btn businora-btn--red businora-btn-delete-slide" data-index="${ idx }">Delete slide</button>
			</div>
			<div class="businora-generator-slide__regen-box businora-mt-md ${ HIDDEN_CLASS }" id="businora-regen-box-${ idx }">
				<textarea class="businora-input businora-regen-prompt-input" placeholder="Explain how to adjust or redraw the image here..."></textarea>
				<button type="button" class="businora-btn businora-btn--primary businora-btn-regen-submit businora-mt-xs" data-index="${ idx }">Submit Prompt</button>
			</div>
		`;

		// Bind events.
		slide.querySelector( '.businora-btn-regen-trigger' ).addEventListener( 'click', () => {
			document.getElementById( `businora-regen-box-${ idx }` )?.classList.toggle( HIDDEN_CLASS );
		} );

		slide.querySelector( '.businora-btn-regen-submit' ).addEventListener( 'click', ( e ) => handleRegenerateSlide( e, idx ) );
		slide.querySelector( '.businora-btn-delete-slide' ).addEventListener( 'click', () => handleDeleteSlide( idx ) );
	}

	function renderSlideError( idx, title, errorMsg ) {
		const slide = document.getElementById( `businora-generator-slide-${ idx }` );
		if ( ! slide ) {
			return;
		}

		slide.classList.remove( 'businora-skeleton' );
		slide.innerHTML = `
			<div class="businora-generator-slide__preview businora-generator-slide__preview--error">
				<p><strong>Failed to generate image for concept:</strong></p>
				<p><em>"${ escapeHtml( title ) }"</em></p>
				<span class="error-msg-box">${ escapeHtml( errorMsg ) }</span>
			</div>
			<div class="businora-generator-slide__controls">
				<button type="button" class="businora-btn businora-btn--secondary businora-btn-regen-trigger" data-index="${ idx }">Retry / Custom Prompt</button>
				<button type="button" class="businora-btn businora-btn--red businora-btn-delete-slide" data-index="${ idx }">Delete slide</button>
			</div>
			<div class="businora-generator-slide__regen-box businora-mt-md ${ HIDDEN_CLASS }" id="businora-regen-box-${ idx }">
				<textarea class="businora-input businora-regen-prompt-input" placeholder="Explain the custom prompt to redraw this image..."></textarea>
				<button type="button" class="businora-btn businora-btn--primary businora-btn-regen-submit businora-mt-xs" data-index="${ idx }">Submit Prompt</button>
			</div>
		`;

		slide.querySelector( '.businora-btn-regen-trigger' ).addEventListener( 'click', () => {
			document.getElementById( `businora-regen-box-${ idx }` )?.classList.toggle( HIDDEN_CLASS );
		} );

		slide.querySelector( '.businora-btn-regen-submit' ).addEventListener( 'click', ( e ) => handleRegenerateSlide( e, idx ) );
		slide.querySelector( '.businora-btn-delete-slide' ).addEventListener( 'click', () => handleDeleteSlide( idx ) );
	}

	async function handleRegenerateSlide( e, idx ) {
		const btn = e.target;
		btn.disabled = true;
		const originalText = btn.textContent;
		btn.textContent = 'Regenerating...';

		const slide = document.getElementById( `businora-generator-slide-${ idx }` );
		const textarea = slide?.querySelector( '.businora-regen-prompt-input' );
		const manualPrompt = textarea?.value ?? '';

		// Retrieve matching concept properties with safe slide-index fallbacks.
		const defaultType    = idx === 0 ? 'featured' : 'inline';
		const defaultConcept = idx === 0 ? ( state.title || 'Featured Post Image' ) : `Section ${ idx } Concept`;

		const currentImage = ( state.images && state.images[ idx ] && state.images[ idx ].concept )
			? state.images[ idx ]
			: { type: defaultType, concept: defaultConcept, ai_concept: defaultConcept, heading_index: idx };

		const aiConceptToSend = currentImage.ai_concept || currentImage.concept;

		// Set slide to skeleton loading state
		slide.classList.add( 'businora-skeleton' );
		slide.innerHTML = `
			<div class="businora-generator-slide__preview">
				<div class="businora-slide-loading-overlay">
					<span class="businora-slide-loading-text">Queueing regeneration request...</span>
				</div>
			</div>
		`;

		try {
			// 1. Start regeneration job (<1s)
			const startResponse = await fetch( businoraData.ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: new URLSearchParams( {
					action: 'businora_generator_start_job',
					nonce: businoraData.nonces.dashboard_generator,
					image_type: currentImage.type,
					concept_title: aiConceptToSend, // AI concept is sent for prompt composition
					post_title: state.title,
					manual_prompt: manualPrompt,
					existing_image_url: currentImage.url || '',
					content: state.content
				} )
			} );
			const startResult = await startResponse.json();

			if ( ! startResult.success ) {
				renderSlideError( idx, currentImage.concept, startResult.data?.message || 'Regeneration queueing failed.' );
				window.businoraToast( startResult.data?.message || 'Regeneration queueing failed.', 'error' );
				return;
			}

			if ( startResult.data?.image_url ) {
				const imgData = {
					type: currentImage.type,
					concept: currentImage.concept,
					ai_concept: aiConceptToSend,
					url: startResult.data.image_url,
					heading_index: currentImage.heading_index,
					meta: startResult.data
				};
				state.images[ idx ] = imgData;
				renderSlide( idx, imgData );
				window.businoraToast( 'Slide image regenerated successfully.', 'success' );
				return;
			}

			const jobId = startResult.data?.job_id;
			if ( ! jobId ) {
				renderSlideError( idx, currentImage.concept, 'No job ID received for regeneration.' );
				window.businoraToast( 'No job ID received.', 'error' );
				return;
			}

			// 2. Short-poll job status
			const maxAttempts = 48; // 48 * 2.5s = 120s
			let attempts = 0;
			let completed = false;

			while ( attempts < maxAttempts ) {
				await new Promise( resolve => setTimeout( resolve, 2500 ) );
				attempts++;

				const pollResponse = await fetch( businoraData.ajaxUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: new URLSearchParams( {
						action: 'businora_generator_check_job',
						nonce: businoraData.nonces.dashboard_generator,
						job_id: jobId
					} )
				} );

				let pollResult;
				try {
					pollResult = await pollResponse.json();
				} catch ( pollErr ) {
					continue;
				}

				if ( ! pollResult.success ) {
					renderSlideError( idx, currentImage.concept, pollResult.data?.message || 'Job status check failed.' );
					window.businoraToast( pollResult.data?.message || 'Job status check failed.', 'error' );
					return;
				}

				const jobData = pollResult.data || {};
				if ( jobData.status === 'completed' && jobData.image_url ) {
					const imgData = {
						type: currentImage.type,
						concept: currentImage.concept,
						ai_concept: aiConceptToSend,
						url: jobData.image_url,
						heading_index: currentImage.heading_index,
						meta: jobData
					};
					state.images[ idx ] = imgData;
					renderSlide( idx, imgData );
					window.businoraToast( 'Slide image regenerated successfully.', 'success' );
					completed = true;
					break;
				} else if ( jobData.status === 'failed' ) {
					renderSlideError( idx, currentImage.concept, jobData.error_message || 'Regeneration failed.' );
					window.businoraToast( jobData.error_message || 'Regeneration failed.', 'error' );
					completed = true;
					break;
				}
			}

			if ( ! completed ) {
				renderSlideError( idx, currentImage.concept, 'Regeneration timed out after 2 minutes.' );
				window.businoraToast( 'Regeneration timed out.', 'error' );
			}
		} catch ( err ) {
			renderSlideError( idx, currentImage.concept, 'Regeneration communication error.' );
			window.businoraToast( 'Regeneration communication error.', 'error' );
		} finally {
			btn.disabled = false;
			btn.textContent = originalText;
		}
	}

	function handleDeleteSlide( idx ) {
		if ( ! confirm( 'Are you sure you want to discard this image preview slide?' ) ) {
			return;
		}

		// Remove slide markup.
		const slide = document.getElementById( `businora-generator-slide-${ idx }` );
		if ( slide ) {
			slide.remove();
		}

		// Remove from arrays.
		state.images[ idx ] = null;

		// Move slider index to first non-null.
		const wrapper = document.getElementById( 'businora-slides-container' );
		const remainingSlides = wrapper.querySelectorAll( '.businora-generator-slide' );

		if ( remainingSlides.length === 0 ) {
			wrapper.innerHTML = `
				<div class="businora-generator-slide__preview businora-generator-slide__preview--empty">
					<p>All visual previews discarded. Close modal or restart concepts.</p>
				</div>
			`;
			state.activeSlide = 0;
			updateSliderCounter( 0 );
			return;
		}

		// Show first remaining slide.
		remainingSlides.forEach( ( slide, index ) => {
			slide.classList.toggle( HIDDEN_CLASS, index !== 0 );
		} );
		state.activeSlide = 0;
		updateSliderCounter( remainingSlides.length );
	}

	function navigateSlider( direction ) {
		const wrapper = document.getElementById( 'businora-slides-container' );
		const slides  = wrapper.querySelectorAll( '.businora-generator-slide' );

		if ( slides.length <= 1 ) {
			return;
		}

		slides[ state.activeSlide ].classList.add( HIDDEN_CLASS );

		state.activeSlide += direction;
		if ( state.activeSlide >= slides.length ) {
			state.activeSlide = 0;
		} else if ( state.activeSlide < 0 ) {
			state.activeSlide = slides.length - 1;
		}

		slides[ state.activeSlide ].classList.remove( HIDDEN_CLASS );
		updateSliderCounter( slides.length );
	}

	function updateSliderCounter( totalCount ) {
		const counter = document.getElementById( 'businora-generator-slide-counter' );
		if ( counter ) {
			counter.textContent = totalCount === 0 ? '0 / 0' : `${ state.activeSlide + 1 } / ${ totalCount }`;
		}
	}

	// ── Generator Completion ─────────────────────────────────────────────────

	async function handleCompleteGenerator( e ) {
		const btn = e.target;
		btn.disabled = true;
		const originalText = btn.textContent;
		btn.textContent = 'Importing to Gallery...';

		// Compile final non-deleted images list.
		const finalImages = state.images.filter( ( item ) => item !== null );

		if ( finalImages.length === 0 ) {
			window.businoraToast( 'Please generate and approve at least one visual preview slide.', 'error' );
			btn.disabled = false;
			btn.textContent = originalText;
			return;
		}

		showLoader( 'Downloading approved images and updating the blog post...' );

		try {
			const response = await fetch( businoraData.ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: new URLSearchParams( {
					action: 'businora_generator_complete',
					nonce: businoraData.nonces.dashboard_generator,
					post_id: state.postId,
					title: state.title,
					content: state.content,
					images: JSON.stringify( finalImages )
				} )
			} );
			const result = await response.json();

			if ( result.success ) {
				window.businoraToast( result.data?.message || 'Image generation complete. Post files updated!', 'success' );
				closeModal();
				
				// Redirect to post editor.
				if ( result.data?.edit_url ) {
					setTimeout( () => {
						window.location.href = result.data.edit_url;
					}, 1000 );
				}
			} else {
				window.businoraToast( result.data?.message || 'Final import failed.', 'error' );
			}
		} catch ( error ) {
			window.businoraToast( 'Final import connection failed.', 'error' );
		} finally {
			btn.disabled = false;
			btn.textContent = originalText;
			hideLoader();
		}
	}



	// ── Bootstrap ────────────────────────────────────────────────────────────

	document.addEventListener( 'DOMContentLoaded', () => {
		if ( document.getElementById( 'businora-dashboard' ) ) {
			initGenerator();
		}
	} );

}() );
