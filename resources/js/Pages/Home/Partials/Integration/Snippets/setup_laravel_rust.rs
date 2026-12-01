// src/app.rs
Application::configure()
    .with_providers(|providers| {
        providers.add(simplestats::SimplestatsServiceProvider::new().track_users::<User>());
    })

// src/models/user.rs
impl simplestats::TrackablePerson for User {}
