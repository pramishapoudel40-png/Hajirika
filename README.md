## Designed and developed by Pramisha Poudel and Sarmila Subedi.
 
## Password reset setup

Import `migrations/add_password_reset_tokens.sql` into the database once. The application uses PHP `mail()` to deliver reset links; configure XAMPP/sendmail or an SMTP mail relay for your environment.
