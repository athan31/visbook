/**
 * navbar.js
 * Handles logout confirmation
 */

document.addEventListener('DOMContentLoaded', function() {
    // Logout confirmation
    var logoutLinks = document.querySelectorAll('a[href="logout.php"]');
    logoutLinks.forEach(function(logoutLink) {
        logoutLink.addEventListener('click', function(e) {
            if (!confirm('Apakah Anda yakin ingin logout?')) {
                e.preventDefault();
            }
        });
    });

    // Periodic session role check to keep tabs in sync with server-side role
    // If the role changes in another tab/device, refresh this tab so UI updates.
    function checkRole() {
        fetch('check_session.php', { method: 'GET', credentials: 'include' })
            .then(res => res.json())
            .then(data => {
                if (!data.logged_in) {
                    // if logged out server-side, force reload to login
                    if (window.currentRole && window.currentRole !== 'guest') {
                        window.location.reload();
                    }
                    return;
                }
                if (typeof window.currentRole !== 'undefined' && data.user_role && data.user_role !== window.currentRole) {
                    // role changed; reload to reflect correct UI and permissions
                    console.log('Role changed from', window.currentRole, 'to', data.user_role, '— reloading');
                    window.location.reload();
                }
            })
            .catch(()=>{});
    }

    setInterval(checkRole, 5000);
});