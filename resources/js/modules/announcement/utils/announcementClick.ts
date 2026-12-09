import { http } from "@inertiajs/react";

import { click } from "@/shared/wayfinder/actions/App/Modules/Announcement/Controllers/AnnouncementClickController";

/**
 * Tell the server that the signed-in user followed an announcement's button. The request is not awaited and any
 * failure (network, 403 or 429) is ignored on purpose: the user asked to navigate, not to record a click, so the
 * navigation goes on and nothing is shown.
 *
 * @param announcementId The id of the announcement whose button was followed.
 */
export function recordAnnouncementClick(announcementId: number): void {
  http
    .getClient()
    .request({
      headers: { Accept: "application/json" },
      method: "post",
      url: click(announcementId).url,
    })
    .catch(() => undefined);
}
