import { FeatureUnavailable, usePublicWebsiteFeatures } from './PublicWebsiteFeatures'
import {
  PublicSettingText,
  usePublicWebsiteSettings,
} from './PublicWebsiteSettings'

export default function WebsiteNotice() {
  const values = usePublicWebsiteSettings()
  const features = usePublicWebsiteFeatures()

  return (
    <>
      {values?.['notice.enabled'] && (
        <PublicSettingText
          settingKey="notice.message"
          label="Thông báo website"
          className="rounded-none border-x-0 text-center"
        />
      )}
      {features?.['maintenance.active'] === true && (
        values?.['maintenance.message']?.trim() ? (
          <PublicSettingText
            settingKey="maintenance.message"
            label="Thông báo bảo trì"
            className="rounded-none border-x-0 text-center"
          />
        ) : (
          <FeatureUnavailable
            feature="orders"
            className="rounded-none border-x-0 text-center"
          />
        )
      )}
    </>
  )
}
