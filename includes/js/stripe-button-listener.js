/*
 REST based comms to server.
 Adds a click event listener to every element that has a css class "mswr-stripe-payment"
 Initiates a REST protocol and also passes every css class on the element as a data array
*/

document.addEventListener( 'DOMContentLoaded', function () {

	// Target all buttons with the class 'mswr-stripe-payment'
	const buttons = document.querySelectorAll( '.mswr-stripe-payment' );

	buttons.forEach( button => {
		
		button.addEventListener( 'click', function ( event ) {
			
			event.preventDefault();
			document.body.style.cursor = 'progress';

//alert( 'url = ' + customRest.restUrl );

			const params = this.dataset.params ? JSON.parse( this.dataset.params ) : null;	
					
//			console.log( 'params ' + this.dataset.params );
//			console.log( 'customRest = ' + JSON.stringify( customRest ) );
			
			fetch( customRest.restUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': customRest.nonce,
				},
				body: JSON.stringify( { 
					button_id: this.id, 
					class_list: Array.from( this.classList ),
					params: params,
				} ),
				credentials: 'same-origin',
			})
			.then( response => {

				if ( !response.ok ) {

					// If the response is not ok, convert it to JSON to read the error details
					return response.json().then( errorData => {
						
						throw new Error( errorData.message || 'Unknown error', { cause: errorData.code || 'unknown code' } );
					});
				}
				return response.json();
      } )
			.then( data => {
//				console.log( data.sessionId ); // log success message
				const stripe = Stripe( customRest.publicKey );
				stripe.redirectToCheckout( { sessionId: data.sessionId } );
//				location.reload;
			})
			.catch( error => {
				console.error( 'Error:', error );
				alert( error.message );
			})
			.finally( () => {
				// Change the cursor back to 'default' after fetch is completed (success or failure)
				document.body.style.cursor = 'default';
			});			
		});
	});
});
