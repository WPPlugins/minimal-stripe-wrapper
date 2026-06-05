// show a modal popup near the initiating mouse clcik ensure it stays on-screen
// 
function mswr_showModal( event, content, modalWidth = 500, modalHeight = 500 ) {
	try {
    if ( typeof content === "object" ) {
//			content = JSON.parse( content ); // Ensure it's parsed correctly
			content = JSON.stringify( content, null, 2 ); // Pretty-print it
		}
	} 
	catch (e) {
		console.error( "Invalid JSON:", e );
	}

	const modal = document.getElementById( "mswr-modal" );
	const overlay = document.getElementById( "mswr-modal-overlay" );
	const modalText = document.getElementById( "mswr-modal-text" );

	modalText.innerText = content;
	modal.style.display = "block";
	overlay.style.display = "block";
	
	modal.style.width = modalWidth + 'px';
	modal.style.height = modalHeight + 'px';

	// Get viewport dimensions
	const viewportWidth = document.body.clientWidth;
	const viewportHeight = document.body.clientHeight;

	// Get mouse position
	let mouseX = event.clientX;
	let mouseY = event.clientY;

	// Adjust if modal overflows right side
	if ( mouseX + modalWidth > viewportWidth ) {
		mouseX = viewportWidth - modalWidth - 10;
	}

	// Adjust if modal overflows bottom
	if ( mouseY + modalHeight > viewportHeight ) {
		mouseY = viewportHeight - modalHeight - 10;
	}

	// Ensure modal doesn't go off the top or left
	mouseX = Math.max( 10, mouseX );
	mouseY = Math.max( 10, mouseY );

	// Apply position
	modal.style.left = mouseX + "px";
	modal.style.top = mouseY + "px";
}

document.addEventListener( "DOMContentLoaded", function () {

	// reveal log content in modal
	document.querySelectorAll( ".mswr-reveal" ).forEach( el => {

		el.addEventListener( "click", function ( event ) {

			mswr_showModal( event, this.dataset.content );
		});
	});

  // Close when clicking outside the modal (on the overlay)
  overlay = document.getElementById( "mswr-modal-overlay" );
  if ( overlay ) {
		overlay.addEventListener( "click", function ( event ) {

			// ensure that the target is the overlay.. not events bubbled up from the modal itself.. 
			// this prevents clicking on the modal to close .. so we can copy text from the modal
			if ( event.target === this ) { 
				document.getElementById( "mswr-modal" ).style.display = "none";
				document.getElementById( "mswr-modal-overlay" ).style.display = "none";
			}
		});
	}
	
	// handle the click-to-copy-to-clipboard function	
	document.querySelectorAll( ".mswr-copy-container" ).forEach( copyContainer => {
		const tooltip = copyContainer.querySelector( ".mswr-copy-tooltip" );

		copyContainer.addEventListener( "click", function () {
			
			const endpoint = copyContainer.querySelector( ".mswr-copy-text" ).innerText;
			navigator.clipboard.writeText( endpoint ).then( () => {
				
				tooltip.innerText = "Copied!";
				setTimeout( () => tooltip.innerText = "Click to copy", 2000 );
				
			}).catch( err => {
				
				console.error( "Failed to copy: ", err );
			});
		});
	});
	
});

