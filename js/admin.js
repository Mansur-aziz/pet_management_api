(function ($, Drupal) {
  'use strict';

  Drupal.behaviors.petManagementApi = {
    attach: function (context, settings) {
      // Auto-refresh stats every 30 seconds
      $('.pet-management-admin', context).once('petManagementApi').each(function () {
        var $container = $(this);
        
        // Add a timestamp to show when stats were last updated
        var timestamp = new Date().toLocaleTimeString();
        $container.find('.pet-stats').append(
          '<div class="stat-item"><small>Last updated: ' + timestamp + '</small></div>'
        );
        
        // Set up auto-refresh (optional)
        if (settings.petManagementApi && settings.petManagementApi.autoRefresh) {
          setInterval(function() {
            location.reload();
          }, 30000);
        }
      });

      // Add confirmation for operations
      $('.pet-list-admin a[href*="delete"]', context).once('deleteConfirm').click(function (e) {
        if (!confirm(Drupal.t('Are you sure you want to delete this pet?'))) {
          e.preventDefault();
          return false;
        }
      });

      // Make stats clickable for more details
      $('.stat-item', context).once('statClickable').click(function () {
        var $this = $(this);
        if ($this.find('p').text().includes('Total Pets')) {
          window.location.href = '/admin/config/services/pet-management-api/pets';
        }
      });
    }
  };

})(jQuery, Drupal);