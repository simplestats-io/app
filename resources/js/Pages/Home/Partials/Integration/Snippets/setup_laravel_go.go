// bootstrap/app.go
Packages: []laravel.Package{
	simplestats.New(
		simplestats.TrackUsers[models.User](),       // no methods needed
		simplestats.TrackPayments[models.Payment](), // implements TrackablePayment
	),
},
